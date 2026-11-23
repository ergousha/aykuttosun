<?php

declare(strict_types=1);

namespace App\Filament;

use Filament\Support\Contracts\HasLabel;

/**
 * Panel menü grupları (docs/uygulama-plani.md §6), menüdeki sırayla. "Özet" (dashboard) grup değil,
 * en üstteki sayfadır. Kaynakta: protected static string|\UnitEnum|null $navigationGroup = NavigationGroup::Writings;
 */
enum NavigationGroup: string implements HasLabel
{
    case DailyWisdom = 'daily-wisdom';
    case Writings = 'writings';
    case Collection = 'collection';
    case Talks = 'talks';
    case Events = 'events';
    case Media = 'media';
    case Site = 'site';
    case Administration = 'administration';

    public function getLabel(): string
    {
        return match ($this) {
            self::DailyWisdom => 'Günlük Hikmet',
            self::Writings => 'Yazılar',
            self::Collection => 'Külliyat',
            self::Talks => 'Sohbetler',
            self::Events => 'Etkinlikler',
            self::Media => 'Medya',
            self::Site => 'Site',
            self::Administration => 'Yönetim',
        };
    }
}
