<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\MessagingBlock;
use App\Domain\Events\MessagingEligibility;
use App\Models\BlockedNumber;
use App\Models\EventRegistration;

/**
 * Mesaj gönderim kapısı (TG-SEC-14 "Rızası olmayan numaraya mesaj gönderilemez", İG §4.7.3 Engellenenler).
 * WhatsApp gönderimi (D2) HER alıcı için, kuyruğa almadan önce VE iş çalışırken yeniden çağırır:
 *
 *   if (! $gate->canMessage($registration)) { … gönderme, nedeni $gate->reason($registration)?->message() }
 *   $reasons = $gate->reasonsFor($registrations);   // toplu gönderimde tek engel sorgusu: [id => ?MessagingBlock]
 *
 * Kural (MessagingEligibility): anonim değil, telefon var, rıza kaydı var ve geri alınmamış, numara engelli değil.
 * Başvurunun durumu (onaylı mı) burada denetlenmez; şablona göre gönderim modülü seçer.
 */
final readonly class MessagingGate
{
    public function canMessage(EventRegistration $registration): bool
    {
        return ! $this->reason($registration) instanceof MessagingBlock;
    }

    public function reason(EventRegistration $registration): ?MessagingBlock
    {
        return $this->evaluate($registration, $registration->phone_e164 !== null && BlockedNumber::isBlocked($registration->phone_e164));
    }

    /**
     * @param  iterable<EventRegistration>  $registrations
     * @return array<int, MessagingBlock|null> başvuru kimliği → engel (null: gönderilebilir)
     */
    public function reasonsFor(iterable $registrations): array
    {
        $list = [];
        $phones = [];

        foreach ($registrations as $registration) {
            $list[] = $registration;

            if ($registration->phone_e164 !== null) {
                $phones[] = $registration->phone_e164;
            }
        }

        $blocked = $phones === []
            ? []
            : array_flip(BlockedNumber::query()->whereIn('phone_e164', array_values(array_unique($phones)))->pluck('phone_e164')->all());

        $reasons = [];

        foreach ($list as $registration) {
            $reasons[$registration->id] = $this->evaluate($registration, isset($blocked[(string) $registration->phone_e164]));
        }

        return $reasons;
    }

    private function evaluate(EventRegistration $registration, bool $blocked): ?MessagingBlock
    {
        return MessagingEligibility::check(
            hasPhone: $registration->phone_e164 !== null,
            anonymized: $registration->isAnonymized(),
            hasConsent: $registration->hasConsent(),
            consentWithdrawn: $registration->consent_withdrawn_at !== null,
            blocked: $blocked,
        );
    }
}
