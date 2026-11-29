<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * "Bu kişiye mesaj gönderilebilir mi?" kuralı (TG-SEC-14: "Rızası olmayan numaraya mesaj gönderilemez"; İG §4.7.3
 * Engellenenler). Saf kuraldır; veritabanından okuyan karşılığı App\Support\Events\MessagingGate::canMessage().
 * Başvurunun durumu (onaylı mı) bu kuralın parçası değildir: hangi durumdakilere hangi şablonun gideceği
 * gönderim modülünün (D2) kararıdır.
 */
final class MessagingEligibility
{
    /**
     * Engel yoksa null; varsa ilk engel (öncelik: anonim → numara yok → rıza yok → rıza geri alındı → engelli).
     */
    public static function check(bool $hasPhone, bool $anonymized, bool $hasConsent, bool $consentWithdrawn, bool $blocked): ?MessagingBlock
    {
        return match (true) {
            $anonymized => MessagingBlock::Anonymized,
            ! $hasPhone => MessagingBlock::NoPhone,
            ! $hasConsent => MessagingBlock::NoConsent,
            $consentWithdrawn => MessagingBlock::ConsentWithdrawn,
            $blocked => MessagingBlock::Blocked,
            default => null,
        };
    }
}
