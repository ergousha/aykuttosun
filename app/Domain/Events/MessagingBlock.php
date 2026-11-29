<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Bir başvuru sahibine WhatsApp mesajı gönderilememesinin nedeni (TG-SEC-14, İG §4.7.3–4.7.4).
 */
enum MessagingBlock: string
{
    case NoPhone = 'no_phone';
    case Anonymized = 'anonymized';
    case NoConsent = 'no_consent';
    case ConsentWithdrawn = 'consent_withdrawn';
    case Blocked = 'blocked';

    public function message(): string
    {
        return match ($this) {
            self::NoPhone => 'Telefon numarası yok.',
            self::Anonymized => 'Katılımcı verisi anonimleştirilmiş.',
            self::NoConsent => 'Açık rıza kaydı yok; mesaj gönderilemez.',
            self::ConsentWithdrawn => 'Açık rıza geri alınmış; mesaj gönderilemez.',
            self::Blocked => 'Numara Engellenenler listesinde.',
        };
    }
}
