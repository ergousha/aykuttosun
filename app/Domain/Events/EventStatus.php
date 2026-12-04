<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Etkinlik durumu (#65: Planlandı, Başvuruya Açık, İptal Edildi, Tamamlandı).
 *
 * Saklanmaz, sorgu anında hesaplanır (EventAvailability::status()): yalnızca "İptal Edildi" editörün kararıdır
 * (events.cancelled_at); diğerleri saat ve başvuru penceresinden türetilir.
 */
enum EventStatus: string implements HasColor, HasIcon, HasLabel
{
    case Planned = 'planned';
    case RegistrationOpen = 'registration_open';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planned => 'Planlandı',
            self::RegistrationOpen => 'Başvuruya Açık',
            self::Cancelled => 'İptal Edildi',
            self::Completed => 'Tamamlandı',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planned => 'gray',
            self::RegistrationOpen => 'success',
            self::Cancelled => 'danger',
            self::Completed => 'info',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Planned => 'heroicon-o-calendar',
            self::RegistrationOpen => 'heroicon-o-pencil-square',
            self::Cancelled => 'heroicon-o-x-circle',
            self::Completed => 'heroicon-o-check-badge',
        };
    }
}
