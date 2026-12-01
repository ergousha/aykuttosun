<?php

declare(strict_types=1);

namespace App\Filament\Pages;

use App\Domain\Statistics\StatsPeriod;
use App\Filament\NavigationGroup;
use App\Filament\Widgets\Statistics\StatisticsChart;
use App\Filament\Widgets\Statistics\StatisticsTotals;
use App\Filament\Widgets\Statistics\TopContentTable;
use App\Models\User;
use BackedEnum;
use Filament\Forms\Components\Select;
use Filament\Pages\Dashboard as BaseDashboard;
use Filament\Pages\Dashboard\Concerns\HasFiltersForm;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Widgets\Widget;
use Filament\Widgets\WidgetConfiguration;
use Illuminate\Contracts\Support\Htmlable;
use UnitEnum;

/**
 * Yönetim › İstatistikler (TG-APP-25, İG §8 "Sade İstatistik", plan §6): dönem seçimiyle toplamlar, günlük grafik ve
 * en çok okunan yazılar, şiirler, risaleler ile en çok dinlenenler. Veriler çerezsiz, IP'siz günlük toplamlardır
 * (content_stats_daily). Editör ve Admin görür (plan §4.9: istatistik Editör'e kapalı alanlar arasında değildir).
 */
class Statistics extends BaseDashboard
{
    use HasFiltersForm;

    public const StatsPeriod DEFAULT_PERIOD = StatsPeriod::Last30Days;

    #[\Override]
    protected static string $routePath = '/istatistikler';

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBar;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Administration;

    #[\Override]
    protected static ?int $navigationSort = 50;

    #[\Override]
    protected static ?string $navigationLabel = 'İstatistikler';

    #[\Override]
    protected static ?string $title = 'İstatistikler';

    /** Ana kapsayıcı data-test="istatistikler" taşır (senaryolar). */
    #[\Override]
    protected string $view = 'filament.pages.istatistikler';

    public static function canAccess(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->canManageContent();
    }

    #[\Override]
    public function getTitle(): string|Htmlable
    {
        return 'İstatistikler';
    }

    public function filtersForm(Schema $schema): Schema
    {
        return $schema->components([
            Select::make('period')
                ->label('Dönem')
                ->options(StatsPeriod::options())
                ->default(self::DEFAULT_PERIOD->value)
                ->selectablePlaceholder(false)
                ->native(false)
                ->extraAttributes(['data-test' => 'istatistik-donem']),
        ]);
    }

    /**
     * @return array<class-string<Widget>|WidgetConfiguration>
     */
    #[\Override]
    public function getWidgets(): array
    {
        return [
            StatisticsTotals::class,
            StatisticsChart::class,
            TopContentTable::make(['group' => 'yazilar']),
            TopContentTable::make(['group' => 'siirler']),
            TopContentTable::make(['group' => 'risaleler']),
            TopContentTable::make(['group' => 'dinlenenler']),
            TopContentTable::make(['group' => 'begenilen_sozler']),
            TopContentTable::make(['group' => 'diger']),
        ];
    }
}
