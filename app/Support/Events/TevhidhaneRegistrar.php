<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\ApprovalMode;
use App\Domain\Events\ConsentMethod;
use App\Domain\Events\RegistrationClosure;
use App\Domain\Events\RegistrationResult;
use App\Domain\Events\RegistrationSource;
use App\Domain\Events\RegistrationStatus;
use App\Models\BlockedEmail;
use App\Models\ConsentText;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use Illuminate\Database\UniqueConstraintViolationException;
use Psr\Log\LoggerInterface;

/**
 * Doğrulanmış site üyesinin Tevhidhâne etkinliğine başvurusunu kaydeder (#65, TG-APP-15, TG-DB-07).
 *
 * - Yalnızca etkin, e-postası doğrulanmış, engellenmemiş (ve e-postası blocked_emails listesinde olmayan) üyeler başvurabilir.
 * - Üye profilindeki ad soyad, e-posta, şehir (isteğe bağlı güncellenebilir) ve telefon (isteğe bağlı) otomatik taşınır.
 * - Aynı üye aynı etkinliğe yalnızca bir kez başvurabilir ((event_id, member_id) benzersiz indeksi).
 * - Otomatik onaylı etkinlikte başvuru hemen onaylanır ve onay e-postası kuyruğa alınır.
 */
final readonly class TevhidhaneRegistrar
{
    public function __construct(
        private RegistrationApprover $approver,
        private ConsentRecorder $consents,
        private LoggerInterface $log,
    ) {}

    public function apply(
        Event $event,
        Member $member,
        ?string $city = null,
        ?string $note = null,
        bool $wantsContinuation = false,
    ): RegistrationResult {
        if (! $member->canSignIn() || ! $member->hasVerifiedEmail() || BlockedEmail::isBlocked($member->email)) {
            return RegistrationResult::Blocked;
        }

        if ($event->availability()->closure() instanceof RegistrationClosure) {
            return RegistrationResult::Closed;
        }

        if (EventRegistration::query()->forMember($event->id, $member->id)->exists()) {
            return RegistrationResult::Duplicate;
        }

        $trimmedCity = is_string($city) && trim($city) !== '' ? trim($city) : $member->city;
        $trimmedNote = is_string($note) && trim($note) !== '' ? trim($note) : null;

        $registration = new EventRegistration([
            'event_id' => $event->id,
            'member_id' => $member->id,
            'full_name' => $member->full_name,
            'email' => $member->email,
            'phone_e164' => $member->phone_e164,
            'city' => $trimmedCity,
            'note' => $trimmedNote,
            'wants_continuation' => $event->offers_continuation && $wantsContinuation,
            'status' => RegistrationStatus::Pending,
            'source' => RegistrationSource::Form,
        ]);

        $this->attachConsent($registration, $member);

        try {
            $registration->save();
        } catch (UniqueConstraintViolationException) {
            return RegistrationResult::Duplicate;
        }

        $result = RegistrationResult::Received;

        if ($event->approval_mode === ApprovalMode::Automatic) {
            if ($this->approver->approve($registration)) {
                $result = RegistrationResult::Approved;
            }
        }

        $this->log->info('Tevhidhâne başvurusu alındı.', [
            'event_id' => $event->id,
            'registration_id' => $registration->id,
            'member_id' => $member->id,
            'status' => $registration->status->value,
        ]);

        return $result;
    }

    private function attachConsent(EventRegistration $registration, Member $member): void
    {
        if ($member->consent_version !== null && $member->consented_at !== null) {
            $text = ConsentText::query()->where('version', $member->consent_version)->first();

            if ($text instanceof ConsentText) {
                $this->consents->record($registration, $text, ConsentMethod::Form, $member->consented_at);

                return;
            }
        }

        $current = ConsentText::current();

        if ($current instanceof ConsentText) {
            $this->consents->record($registration, $current, ConsentMethod::Form);
        }
    }
}
