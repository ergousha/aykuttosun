<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\ConsentMethod;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Models\BlockedEmail;
use App\Models\BlockedNumber;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Başvuruyu başka bir etkinliğe aktarma ("Önceki haftadan aktar", #65, TG-APP-16).
 *
 * - Üyeye bağlı başvurularda (member_id) aktarım member_id üzerinden yapılır; pasif/engelli/anonim üyeler ve
 *   blocked_emails listesindeki adresler atlanır.
 * - Eski (member_id = null) satırlarda e-posta ve telefon üzerinden geriye uyumlu aktarım desteklenir.
 * - Kontenjan ve yedek liste kaldırılmıştır; "onayla" seçilirse aktarılanların tümü onaylanır ve onay e-postası kuyruğa alınır.
 */
final readonly class RegistrationTransfer
{
    public const string SCOPE_APPROVED = 'approved';

    public const string SCOPE_CONTINUATION = 'continuation';

    public const string SCOPE_BOTH = 'both';

    /** @var array<string, string> */
    public const array SCOPES = [
        self::SCOPE_APPROVED => 'Onaylı katılımcılar',
        self::SCOPE_CONTINUATION => 'Sonraki oturumlara katılmak isteyenler',
        self::SCOPE_BOTH => 'İkisi de (onaylılar ve devam etmek isteyenler)',
    ];

    public function __construct(
        private RegistrationApprover $approver,
        private ConsentRecorder $consents,
    ) {}

    /**
     * @param  iterable<EventRegistration>  $registrations
     */
    public function transfer(iterable $registrations, Event $target, bool $approve = false, ?User $by = null): TransferSummary
    {
        $created = [];
        $duplicates = 0;
        $blocked = 0;
        $skipped = 0;

        foreach ($registrations as $source) {
            if ($source->event_id === $target->id || $source->isAnonymized()) {
                $skipped++;

                continue;
            }

            if ($source->member_id !== null) {
                $member = $source->member ?? Member::query()->find($source->member_id);

                if (! $member instanceof Member || $member->isAnonymized()) {
                    $skipped++;

                    continue;
                }

                if (! $member->canSignIn() || BlockedEmail::isBlocked($member->email)) {
                    $blocked++;

                    continue;
                }

                if (EventRegistration::query()->forMember($target->id, $member->id)->exists()) {
                    $duplicates++;

                    continue;
                }

                $fullName = $member->full_name ?? $source->full_name;
                $email = $member->email ?? $source->email;
                $phone = $member->phone_e164 ?? $source->phone_e164;
                $city = $member->city ?? $source->city;
                $memberId = $member->id;
            } else {
                if ($source->email === null || trim($source->email) === '') {
                    $skipped++;

                    continue;
                }

                if (BlockedEmail::isBlocked($source->email) || ($source->phone_e164 !== null && BlockedNumber::isBlocked($source->phone_e164))) {
                    $blocked++;

                    continue;
                }

                $duplicateExists = $source->phone_e164 !== null
                    ? EventRegistration::query()->where('event_id', $target->id)->where(static function ($query) use ($source): void {
                        $query->where('phone_e164', $source->phone_e164)->orWhere('email', $source->email);
                    })->exists()
                    : EventRegistration::query()->where('event_id', $target->id)->where('email', $source->email)->exists();

                if ($duplicateExists) {
                    $duplicates++;

                    continue;
                }

                $fullName = $source->full_name;
                $email = $source->email;
                $phone = $source->phone_e164;
                $city = $source->city;
                $memberId = null;
            }

            $copy = new EventRegistration([
                'event_id' => $target->id,
                'member_id' => $memberId,
                'full_name' => $fullName,
                'phone_e164' => $phone,
                'email' => $email,
                'city' => $city,
                'wants_continuation' => $source->wants_continuation,
                'status' => RegistrationStatus::Pending,
                'source' => RegistrationSource::Transfer,
                'transferred_from_id' => $source->id,
            ]);
            $this->copyConsent($source, $copy);

            try {
                $copy->save();
            } catch (UniqueConstraintViolationException) {
                $duplicates++;

                continue;
            }

            $created[] = $copy->id;
        }

        $approved = 0;

        if ($approve && $created !== []) {
            $summary = $this->approver->approveMany($target, $created, $by, 'Önceki etkinlikten aktarıldı.');
            $approved = $summary['approved'];
        }

        return new TransferSummary($created, $approved, $duplicates, $blocked, $skipped);
    }

    /**
     * Önceki etkinlikten aktarılacak başvurular (başvuru sırasıyla).
     *
     * @return Collection<int, EventRegistration>
     */
    public function candidates(Event $source, string $scope): Collection
    {
        $query = EventRegistration::query()
            ->with('member')
            ->where('event_id', $source->id)
            ->whereNull('anonymized_at')
            ->orderBy('created_at')
            ->orderBy('id');

        $active = [RegistrationStatus::Pending->value, RegistrationStatus::Approved->value];

        match ($scope) {
            self::SCOPE_APPROVED => $query->where('status', RegistrationStatus::Approved->value),
            self::SCOPE_CONTINUATION => $query->where('wants_continuation', true)->whereIn('status', $active),
            default => $query->where(static fn ($inner) => $inner->where('status', RegistrationStatus::Approved->value)
                ->orWhere(static fn ($continuation) => $continuation->where('wants_continuation', true)->whereIn('status', $active))),
        };

        return $query->get();
    }

    /**
     * Önerilen kaynak: etkinliğin kopyalandığı etkinlik; yoksa aynı serinin bundan önce başlamış son etkinliği.
     */
    public function defaultSourceFor(Event $event): ?Event
    {
        $copiedFrom = $event->copied_from_id === null ? null : Event::query()->withTrashed()->find($event->copied_from_id);

        if ($copiedFrom instanceof Event) {
            return $copiedFrom;
        }

        if ($event->talk_series_id === null) {
            return null;
        }

        return Event::query()
            ->where('talk_series_id', $event->talk_series_id)
            ->whereKeyNot($event->id)
            ->where('starts_at', '<', $event->starts_at)
            ->orderByDesc('starts_at')
            ->first();
    }

    private function copyConsent(EventRegistration $source, EventRegistration $copy): void
    {
        $text = $source->consent_version === null ? null : ConsentText::query()->where('version', $source->consent_version)->first();

        if (! $text instanceof ConsentText || $source->consented_at === null) {
            return;
        }

        $this->consents->record($copy, $text, $source->consent_method ?? ConsentMethod::Form, $source->consented_at);

        if ($source->consent_withdrawn_at !== null) {
            $copy->forceFill(['consent_withdrawn_at' => $source->consent_withdrawn_at]);
        }
    }
}
