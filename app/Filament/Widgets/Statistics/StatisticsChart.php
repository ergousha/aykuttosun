<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Statistics;

use App\Support\Statistics\ContentStatsReport;
use Filament\Widgets\ChartWidget;
use Illuminate\Support\Carbon;

/**
 * İstatistik ekranı: günlük okunma ve dinleme grafiği (TG-APP-25, İG §8). "Tüm zamanlar" ve 12 ayda son 365 gün.
 */
class StatisticsChart extends ChartWidget
{
    use ReadsStatsPeriod;

    /** Sayılar önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    #[\Override]
    protected static bool $isDiscovered = false;

    #[\Override]
    protected ?string $heading = 'Günlük okunma, dinleme ve beğeni';

    #[\Override]
    protected ?string $pollingInterval = null;

    #[\Override]
    protected ?string $maxHeight = '280px';

    #[\Override]
    protected int|string|array $columnSpan = 'full';

    protected function getType(): string
    {
        return 'line';
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function getData(): array
    {
        $series = app(ContentStatsReport::class)->daily($this->period());
        $labels = [];
        $views = [];
        $listens = [];
        $likes = [];

        foreach ($series as $day => $totals) {
            /** @var Carbon $date */
            $date = Carbon::parse($day)->locale('tr');
            $labels[] = $date->translatedFormat('j M');
            $views[] = $totals['views'];
            $listens[] = $totals['listens'];
            $likes[] = $totals['likes'];
        }

        return [
            'datasets' => [
                ['label' => 'Okunma', 'data' => $views, 'borderColor' => '#d97706', 'backgroundColor' => 'rgba(217, 119, 6, 0.15)', 'fill' => true, 'tension' => 0.25],
                ['label' => 'Sesli dinleme', 'data' => $listens, 'borderColor' => '#2563eb', 'backgroundColor' => 'rgba(37, 99, 235, 0.10)', 'fill' => true, 'tension' => 0.25],
                ['label' => 'Beğeni', 'data' => $likes, 'borderColor' => '#b98d3e', 'backgroundColor' => 'rgba(185, 141, 62, 0.12)', 'fill' => true, 'tension' => 0.25],
            ],
            'labels' => $labels,
        ];
    }

    /**
     * @return array<string, mixed>
     */
    #[\Override]
    protected function getOptions(): array
    {
        return [
            'plugins' => ['legend' => ['display' => true]],
            'scales' => ['y' => ['beginAtZero' => true, 'ticks' => ['precision' => 0]]],
        ];
    }
}
