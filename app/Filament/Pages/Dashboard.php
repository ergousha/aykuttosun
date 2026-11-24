<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\Support\Htmlable;

/**
 * "Özet" kontrol ekranı (docs/uygulama-plani.md §6, TG-APP-05). Bileşenler: Filament AccountWidget ve
 * App\Filament\Widgets\OverviewStats (sayılar 60 sn önbellekli). Dalga D3 içerik ve istatistik bileşenlerini ekler.
 */
class Dashboard extends BaseDashboard
{
    #[\Override]
    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedHome;

    #[\Override]
    protected static ?string $navigationLabel = 'Özet';

    /** Ana kapsayıcı data-test="panel-ozet" taşır (TG-TST-04, tests/senaryolar/README.md). */
    #[\Override]
    protected string $view = 'filament.pages.dashboard';

    public function getTitle(): string|Htmlable
    {
        return 'Özet';
    }
}
