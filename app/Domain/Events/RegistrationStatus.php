<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Katılım talebinin (başvurunun) beş durumu (TG-APP-16, İG §4.7.3). Geçişler RegistrationStateMachine'dedir;
 * Onaylandı'ya geçiş YALNIZCA App\Support\Events\CapacityGuard ile yapılır (kontenjan, satır kilidi).
 */
enum RegistrationStatus: string implements HasColor, HasIcon, HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Waitlisted = 'waitlisted';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Onay Bekliyor',
            self::Approved => 'Onaylandı',
            self::Rejected => 'Reddedildi',
            self::Waitlisted => 'Yedek Liste',
            self::Cancelled => 'İptal Edildi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Waitlisted => 'info',
            self::Cancelled => 'gray',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Pending => 'heroicon-o-clock',
            self::Approved => 'heroicon-o-check-circle',
            self::Rejected => 'heroicon-o-x-circle',
            self::Waitlisted => 'heroicon-o-queue-list',
            self::Cancelled => 'heroicon-o-no-symbol',
        };
    }

    /**
     * Kontenjandan yer tutan durum.
     */
    public function occupiesSeat(): bool
    {
        return $this === self::Approved;
    }

    /**
     * Kişinin etkinliğe hâlâ ilgisi süren durumlar (karar bekleyen, onaylı, yedek).
     */
    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Approved, self::Waitlisted], true);
    }

    /**
     * Filament seçenekleri: [değer => Türkçe etiket].
     *
     * @return array<string, string>
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::cases() as $case) {
            $options[$case->value] = $case->getLabel();
        }

        return $options;
    }
}
