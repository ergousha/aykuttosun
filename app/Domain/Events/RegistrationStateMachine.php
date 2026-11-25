<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Başvuru durumu geçişlerinin tek kaynağı (TG-APP-16, İG §4.7.3).
 *
 *   Onay Bekliyor → Onaylandı, Reddedildi, Yedek Liste, İptal Edildi
 *   Yedek Liste   → Onaylandı, Reddedildi, İptal Edildi, Onay Bekliyor
 *   Onaylandı     → İptal Edildi, Reddedildi, Yedek Liste      (onay geri alınabilir; "beklemeye" dönülmez)
 *   Reddedildi    → Onay Bekliyor, Onaylandı, Yedek Liste      (yanlış karar düzeltilir)
 *   İptal Edildi  → Onay Bekliyor, Onaylandı, Yedek Liste      (aynı numara aynı etkinliğe yeniden kayıt
 *                                                              açamaz, TG-DB-07; iptal kaydı canlandırılır)
 * Aynı durumda kalmak her zaman serbesttir. Reddedildi ↔ İptal Edildi arasında geçiş yoktur: ikisi farklı
 * kararlardır (editörün reddi / kişinin ya da etkinliğin iptali), önce yeniden değerlendirmeye alınır.
 *
 * Onaylandı'ya geçişte kontenjan kuralı burada DEĞİL, App\Support\Events\CapacityGuard'dadır (satır kilidi).
 */
final class RegistrationStateMachine
{
    /** @var array<string, list<RegistrationStatus>> */
    private const array TRANSITIONS = [
        'pending' => [RegistrationStatus::Approved, RegistrationStatus::Rejected, RegistrationStatus::Waitlisted, RegistrationStatus::Cancelled],
        'waitlisted' => [RegistrationStatus::Approved, RegistrationStatus::Rejected, RegistrationStatus::Cancelled, RegistrationStatus::Pending],
        'approved' => [RegistrationStatus::Cancelled, RegistrationStatus::Rejected, RegistrationStatus::Waitlisted],
        'rejected' => [RegistrationStatus::Pending, RegistrationStatus::Approved, RegistrationStatus::Waitlisted],
        'cancelled' => [RegistrationStatus::Pending, RegistrationStatus::Approved, RegistrationStatus::Waitlisted],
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
     * Yeni başvurunun ilk durumu. Engelli numara otomatik reddedilir (İG §4.7.3); aksi hâlde her başvuru
     * "Onay Bekliyor" başlar. Otomatik onaylı etkinlikte başvuru ardından CapacityGuard::approve() ile onaylanır
     * (kontenjan doluysa Yedek Liste) — onay her zaman kilit altında verilir.
     */
    public static function initialStatus(bool $blocked): RegistrationStatus
    {
        return $blocked ? RegistrationStatus::Rejected : RegistrationStatus::Pending;
    }

    /**
     * Onay istenen başvurunun kilit altında alacağı durum: yer varsa Onaylandı, yoksa Yedek Liste.
     *
     * @param  int|null  $capacity  null: sınırsız kontenjan
     */
    public static function approvalTarget(?int $capacity, int $approvedCount): RegistrationStatus
    {
        return $capacity === null || $approvedCount < $capacity ? RegistrationStatus::Approved : RegistrationStatus::Waitlisted;
    }
}
