<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Başvuru durumu geçişlerinin tek kaynağı (#65, TG-APP-16).
 *
 *   Onay Bekliyor → Onaylandı, Reddedildi, İptal Edildi
 *   Onaylandı     → İptal Edildi, Reddedildi       (onay geri alınabilir; "beklemeye" dönülmez)
 *   Reddedildi    → Onay Bekliyor, Onaylandı       (yanlış karar düzeltilir)
 *   İptal Edildi  → Onay Bekliyor, Onaylandı       (iptal kaydı canlandırılır)
 *
 * Aynı durumda kalmak her zaman serbesttir. Reddedildi ↔ İptal Edildi arasında geçiş yoktur.
 */
final class RegistrationStateMachine
{
    /** @var array<string, list<RegistrationStatus>> */
    private const array TRANSITIONS = [
        'pending' => [RegistrationStatus::Approved, RegistrationStatus::Rejected, RegistrationStatus::Cancelled],
        'approved' => [RegistrationStatus::Cancelled, RegistrationStatus::Rejected],
        'rejected' => [RegistrationStatus::Pending, RegistrationStatus::Approved],
        'cancelled' => [RegistrationStatus::Pending, RegistrationStatus::Approved],
    ];

    /**
     * @return list<RegistrationStatus> $from durumundan gidilebilen durumlar ($from dahil)
     */
    public static function allowedTargets(RegistrationStatus $from): array
    {
        return [$from, ...self::TRANSITIONS[$from->value]];
    }

    public static function canTransition(RegistrationStatus $from, RegistrationStatus $to): bool
    {
        return in_array($to, self::allowedTargets($from), true);
    }

    /**
     * @throws InvalidRegistrationTransition
     */
    public static function assertCanTransition(RegistrationStatus $from, RegistrationStatus $to): void
    {
        if (! self::canTransition($from, $to)) {
            throw InvalidRegistrationTransition::between($from, $to);
        }
    }

    /**
     * Yeni başvurunun ilk durumu. Engelli hesap/e-posta otomatik reddedilir; aksi hâlde "Onay Bekliyor" başlar.
     */
    public static function initialStatus(bool $blocked): RegistrationStatus
    {
        return $blocked ? RegistrationStatus::Rejected : RegistrationStatus::Pending;
    }
}
