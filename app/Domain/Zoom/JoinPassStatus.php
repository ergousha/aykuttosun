<?php

declare(strict_types=1);

namespace App\Domain\Zoom;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Etkinlik katılım geçiş hakkının (event_join_passes) yaşam döngüsü durumu (#66, #67).
 */
enum JoinPassStatus: string implements HasColor, HasLabel
{
    case NotJoined = 'not_joined';
    case Claimed = 'claimed';
    case InMeeting = 'in_meeting';
    case Left = 'left';
    case Revoked = 'revoked';

    public function getLabel(): string
    {
        return match ($this) {
            self::NotJoined => 'Henüz Girmedi',
            self::Claimed => 'Oturum Başlatıldı (Kilitli)',
            self::InMeeting => 'Odada',
            self::Left => 'Çıktı',
            self::Revoked => 'İptal Edildi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::NotJoined => 'gray',
            self::Claimed => 'warning',
            self::InMeeting => 'success',
            self::Left => 'info',
            self::Revoked => 'danger',
        };
    }

    public function canClaim(): bool
    {
        return $this === self::NotJoined;
    }

    public static function fromState(
        bool $revoked,
        bool $isInMeeting,
        bool $hasLeft,
        bool $hasJoined,
        bool $hasClaimed,
    ): self {
        if ($revoked) {
            return self::Revoked;
        }

        if ($isInMeeting) {
            return self::InMeeting;
        }

        if ($hasLeft) {
            return self::Left;
        }

        if ($hasJoined || $hasClaimed) {
            return self::Claimed;
        }

        return self::NotJoined;
    }
}
