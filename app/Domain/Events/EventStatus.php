<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasIcon;
use Filament\Support\Contracts\HasLabel;

/**
 * Etkinlik durumu (İG §4.7.1: Planlandı, Başvuruya Açık, Kontenjan Doldu, İptal Edildi, Tamamlandı).
 *
 * Saklanmaz, sorgu anında hesaplanır (EventAvailability::status()): yalnızca "İptal Edildi" editörün kararıdır
 * (events.cancelled_at); diğerleri saat, başvuru penceresi ve onaylı sayısından türetilir. Böylece zamanlanmış yayın
 * gibi (TG-DB-04) cron'a bağlı değildir ve hiçbir zaman bayatlamaz. Yayın durumu (ContentStatus: taslak/yayında …)
 * ayrıdır: kaydın sitede görünüp görünmediğini belirler.
 */
enum EventStatus: string implements HasColor, HasIcon, HasLabel
{
    case Planned = 'planned';
    case RegistrationOpen = 'registration_open';
    case Full = 'full';
    case Cancelled = 'cancelled';
    case Completed = 'completed';

    public function getLabel(): string
    {
        return match ($this) {
            self::Planned => 'Planlandı',
            self::RegistrationOpen => 'Başvuruya Açık',
            self::Full => 'Kontenjan Doldu',
            self::Cancelled => 'İptal Edildi',
            self::Completed => 'Tamamlandı',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Planned => 'gray',
            self::RegistrationOpen => 'success',
            self::Full => 'warning',
            self::Cancelled => 'danger',
            self::Completed => 'info',
        };
    }

    public function getIcon(): string
    {
        return match ($this) {
            self::Planned => 'heroicon-o-calendar',
            self::RegistrationOpen => 'heroicon-o-pencil-square',
            self::Full => 'heroicon-o-user-group',
            self::Cancelled => 'heroicon-o-x-circle',
            self::Completed => 'heroicon-o-check-badge',
        };
    }
}
