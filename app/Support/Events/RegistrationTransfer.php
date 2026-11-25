<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\ConsentMethod;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Models\BlockedNumber;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Başvuruyu başka bir etkinliğe aktarma (İG §4.7.3 "Önceki Haftadan Katılımcı Aktarma", TG-APP-16; docs/kararlar.md
 * K-D1-06). Kaynak başvuru olduğu gibi kalır; hedefte yeni bir başvuru açılır:
 *   - kaynak: RegistrationSource::Transfer, transferred_from_id = kaynak başvuru;
 *   - ad, telefon, e-posta, şehir ve devamlılık tercihi kopyalanır (katılım notu etkinliğe özeldir, kopyalanmaz);
 *   - rıza (TG-SEC-14) kaynakla aynı sürüm, yöntem ve zamanla taşınır; geri alınmışsa geri alınmış kalır;
 *   - hedefte aynı numara varsa (TG-DB-07), numara engelliyse veya kayıt anonimse atlanır;
 *   - "onayla" seçilirse aktarılanlar CapacityGuard ile başvuru sırasıyla onaylanır (yer yoksa Yedek Liste).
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
        private CapacityGuard $capacity,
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
            if ($source->event_id === $target->id || $source->isAnonymized() || $source->phone_e164 === null) {
                $skipped++;

                continue;
            }

            if (BlockedNumber::isBlocked($source->phone_e164)) {
                $blocked++;

                continue;
            }

            if (EventRegistration::query()->where('event_id', $target->id)->where('phone_e164', $source->phone_e164)->exists()) {
                $duplicates++;

                continue;
            }

            $copy = new EventRegistration([
                'event_id' => $target->id,
                'full_name' => $source->full_name,
                'phone_e164' => $source->phone_e164,
                'email' => $source->email,
                'city' => $source->city,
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
        $waitlisted = 0;

        if ($approve && $created !== []) {
            $summary = $this->capacity->approveMany($target, $created, $by, 'Önceki etkinlikten aktarıldı.');
            $approved = $summary->approved();
            $waitlisted = $summary->waitlisted();
        }

        return new TransferSummary($created, $approved, $waitlisted, $duplicates, $blocked, $skipped);
    }

    /**
     * Önceki etkinlikten aktarılacak başvurular (başvuru sırasıyla).
     *
     * @return Collection<int, EventRegistration>
     */
    public function candidates(Event $source, string $scope): Collection
    {
        $query = EventRegistration::query()->where('event_id', $source->id)->whereNull('anonymized_at')->orderBy('created_at')->orderBy('id');

        $active = [RegistrationStatus::Pending->value, RegistrationStatus::Approved->value, RegistrationStatus::Waitlisted->value];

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
