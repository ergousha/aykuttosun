<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Pages\WorkQueue;
use App\Models\User;
use App\Support\WorkQueue\GitHubWorkQueueClient;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/**
 * Özet: GitHub iş kuyruğu istatistikleri — açıkta bekleyen iş sayısı ve kapatılan işlerin ortalama kapanma süresi.
 * Yönetici ve Editör görür; veriler GitHubWorkQueueClient önbelleğinden gelir, polling kapalıdır (TG-SEC-04).
 */
class WorkQueueOverview extends StatsOverviewWidget
{
    /** Veriler önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    #[\Override]
    protected static ?int $sort = 3;

    #[\Override]
    protected ?string $pollingInterval = null;

    #[\Override]
    protected ?string $heading = 'İş kuyruğu';

    #[\Override]
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->canManageContent();
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $snapshot = app(GitHubWorkQueueClient::class)->snapshot();
        $url = WorkQueue::getUrl();

        if (! $snapshot->available) {
            return [
                Stat::make('Açık işler', '—')
                    ->description($snapshot->warning ?? 'GitHub verisi şu an alınamıyor')
                    ->color('gray')
                    ->url($url)
                    ->extraAttributes(['data-test' => 'ozet-acik-isler']),
                Stat::make('Ortalama kapanma süresi', '—')
                    ->description('Veri yenilendiğinde güncellenir')
                    ->color('gray')
                    ->url($url)
                    ->extraAttributes(['data-test' => 'ozet-ortalama-kapanma']),
            ];
        }

        $stats = $snapshot->stats();

        return [
            Stat::make('Açık işler', (string) $stats->openCount)
                ->description($snapshot->stale ? 'Önbellekteki son veri · Açıkta bekleyen' : 'Açıkta bekleyen GitHub işleri')
                ->color($stats->openCount > 0 ? 'warning' : 'success')
                ->url($url)
                ->extraAttributes(['data-test' => 'ozet-acik-isler']),
            Stat::make('Ortalama kapanma süresi', $stats->formattedAverageCloseDuration())
                ->description($stats->closedCount > 0
                    ? sprintf('%d kapatılan işin ortalama açık kalma süresi', $stats->closedCount)
                    : 'Henüz kapatılan iş yok')
                ->color('info')
                ->url($url)
                ->extraAttributes(['data-test' => 'ozet-ortalama-kapanma']),
        ];
    }
}
