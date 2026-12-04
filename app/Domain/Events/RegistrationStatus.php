<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Katılım talebinin (başvurunun) dört durumu (#65, TG-APP-16): Onay Bekliyor, Onaylandı, Reddedildi, İptal Edildi.
 * Geçişler RegistrationStateMachine'dedir. Kontenjan ve yedek liste kaldırılmıştır.
 */
enum RegistrationStatus: string implements HasColor, HasIcon, HasLabel
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Rejected = 'rejected';
    case Cancelled = 'cancelled';

    public function getLabel(): string
    {
        return match ($this) {
            self::Pending => 'Onay Bekliyor',
            self::Approved => 'Onaylandı',
            self::Rejected => 'Reddedildi',
            self::Cancelled => 'İptal Edildi',
        };
    }

    /**
     * Tevhidhâne sayfasında üyeye gösterilen canlı durum etiketi (#65).
     */
    public function memberBadgeLabel(): string
    {
        return match ($this) {
            self::Pending => 'Başvurunuz inceleniyor',
            self::Approved => 'Onaylandı',
            self::Rejected => 'Reddedildi',
            self::Cancelled => 'İptal',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Pending => 'warning',
            self::Approved => 'success',
            self::Rejected => 'danger',
            self::Cancelled => 'gray',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Pending => 'heroicon-o-clock',
            self::Approved => 'heroicon-o-check-circle',
            self::Rejected => 'heroicon-o-x-circle',
            self::Cancelled => 'heroicon-o-no-symbol',
        };
    }

    /**
     * Kişinin etkinliğe hâlâ ilgisi süren durumlar (onay bekleyen, onaylı).
     */
    public function isActive(): bool
    {
        return in_array($this, [self::Pending, self::Approved], true);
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
