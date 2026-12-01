<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Statistics;

use App\Support\Statistics\ContentStatsReport;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Number;

/**
 * İstatistik ekranı: dönemin toplam okunma, dinleme ve okunan içerik sayısı (TG-APP-25).
 */
class StatisticsTotals extends StatsOverviewWidget
{
    use ReadsStatsPeriod;

    /** Sayılar önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    #[\Override]
    protected static bool $isDiscovered = false;

    #[\Override]
    protected ?string $pollingInterval = null;

    #[\Override]
    protected int|string|array $columnSpan = 'full';

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $period = $this->period();
        $totals = app(ContentStatsReport::class)->totals($period);

        return [
            Stat::make('Okunma', Number::format($totals['views'], locale: 'tr'))
                ->description($period->getLabel().' · içerik sayfalarının görüntülenmesi')
                ->extraAttributes(['data-test' => 'istatistik-okunma']),
            Stat::make('Sesli dinleme', Number::format($totals['listens'], locale: 'tr'))
                ->description($period->getLabel().' · "Sesli Dinle" oynatmaları')
                ->extraAttributes(['data-test' => 'istatistik-dinleme']),
            Stat::make('Söz beğenisi', Number::format($totals['likes'], locale: 'tr'))
                ->description($period->getLabel().' · söz kartı beğenileri')
                ->extraAttributes(['data-test' => 'istatistik-begeni']),
            Stat::make('Okunan içerik', Number::format($totals['contents'], locale: 'tr'))
                ->description('En az bir kez açılan, dinlenen veya beğenilen'),
        ];
    }
}
