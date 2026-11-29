<?php

declare(strict_types=1);

namespace App\Domain\Site;

use Filament\Support\Contracts\HasLabel;

/**
 * Sitenin varsayılan teması (ayar: site.default_theme). Ziyaretçinin seçimi tarayıcıda (localStorage "td-theme")
 * saklanır ve varsayılandan önce gelir.
 */
enum ThemePreference: string implements HasLabel
{
    case System = 'system';
    case Light = 'light';
    case Dark = 'dark';

    public function getLabel(): string
    {
        return match ($this) {
            self::System => 'Cihaz ayarını izle',
            self::Light => 'Açık tema',
            self::Dark => 'Koyu tema',
        };
    }
}
