<?php

declare(strict_types=1);

namespace App\Filament\Support;

use App\Filament\NavigationGroup;

/**
 * Genel arama sonuç grupları panel menüsündeki sırayla gelir (K-CD2-01): önce menü grubu (NavigationGroup sırası),
 * sonra grup içindeki $navigationSort. Filament kaynakları bu sıraya göre sorgular ve listeler.
 */
trait GlobalSearchInMenuOrder
{
    public static function getGlobalSearchSort(): int
    {
        $group = static::getNavigationGroup();
        $index = $group instanceof NavigationGroup ? array_search($group, NavigationGroup::cases(), true) : false;

        return (int) ($index === false ? count(NavigationGroup::cases()) : $index) * 1000 + (static::getNavigationSort() ?? 0);
    }
}
