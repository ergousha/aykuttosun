<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use App\Domain\Events\MessagingBlock;

/**
 * Bir gönderimde kişinin atlanma nedeni (gönderim özeti ve bildirim). Rıza/engel nedenleri D0'ın MessagingBlock'u
 * ile aynı adlardır (TG-SEC-14).
 */
enum SkipReason: string
{
    case AlreadySent = 'already_sent';
    case NotApproved = 'not_approved';
    case PreviouslyFailed = 'previously_failed';
    case InProgress = 'in_progress';
    case NoPhone = 'no_phone';
    case Anonymized = 'anonymized';
    case NoConsent = 'no_consent';
    case ConsentWithdrawn = 'consent_withdrawn';
    case Blocked = 'blocked';

    public static function fromBlock(MessagingBlock $block): self
    {
        return self::from($block->value);
    }

    public function label(): string
    {
        return match ($this) {
            self::AlreadySent => 'daha önce gönderilmiş',
            self::NotApproved => 'onaylı değil',
            self::PreviouslyFailed => 'önceki mesajı iletilemedi ("Yeniden Gönder" ile gönderilir)',
            self::InProgress => 'önceki denemesi sürüyor (sırada veya yeniden denenecek)',
            self::NoPhone => 'telefon numarası yok',
            self::Anonymized => 'verisi anonimleştirilmiş',
            self::NoConsent => 'açık rızası yok',
            self::ConsentWithdrawn => 'açık rızasını geri almış',
            self::Blocked => 'numara engelli',
        };
    }

    /**
     * {"no_consent": 2, "already_sent": 3} → "2 kişi açık rızası yok, 3 kişi daha önce gönderilmiş"
     *
     * @param  array<string, int>  $counts
     */
    public static function describe(array $counts): string
    {
        $parts = [];

        foreach ($counts as $value => $count) {
            $reason = self::tryFrom($value);

            if ($reason instanceof self && $count > 0) {
                $parts[] = $count.' kişi '.$reason->label();
            }
        }

        return implode(', ', $parts);
    }
}
