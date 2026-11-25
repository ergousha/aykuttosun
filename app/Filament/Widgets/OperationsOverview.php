<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Backups\BackupPolicy;
use App\Filament\Pages\Backups;
use App\Filament\Pages\Trash;
use App\Models\User;
use App\Support\Operations\DashboardData;
use Carbon\CarbonImmutable;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Number;

/**
 * Özet: bakım durumu (TG-APP-05, TG-DB-11, TG-DB-10, TG-SEC-15) — son yedek, yedek indirme uyarısı (7 gün), çöp
 * kutusu ve katılımcı anonimleştirmesinin son çalışması. Yalnızca Admin; sayılar 60 sn önbellekli.
 */
class OperationsOverview extends StatsOverviewWidget
{
    /** Sayılar önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    #[\Override]
    protected static ?int $sort = 2;

    #[\Override]
    protected ?string $pollingInterval = null;

    #[\Override]
    protected ?string $heading = 'Bakım';

    #[\Override]
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->isActiveAdmin();
    }

    /**
     * @return array<Stat>
     */
    protected function getStats(): array
    {
        $data = app(DashboardData::class)->operations();
        $backup = $data['backup'];
        $download = $data['download'];
        $anonymization = $data['anonymization'];

        $backupStat = match (true) {
            $backup['running'] !== null => Stat::make('Son yedek', 'Alınıyor')->description($backup['running'])->color('info'),
            $backup['failed'] !== null => Stat::make('Son yedek', 'Başarısız')->description($backup['failed'])->color('danger'),
            $backup['at'] === null => Stat::make('Son yedek', 'Yok')->description('Henüz yedek alınmadı')->color('danger'),
            default => Stat::make('Son yedek', $this->ago($backup['at']))
                ->description(Number::fileSize($backup['size'], precision: 1))
                ->color(CarbonImmutable::parse($backup['at'])->lessThan(CarbonImmutable::now()->subDays(2)) ? 'danger' : 'success'),
        };

        return [
            $backupStat->url(Backups::getUrl())->extraAttributes(['data-test' => 'ozet-son-yedek']),
            Stat::make('Yedek indirme', $download['at'] === null ? 'Hiç indirilmedi' : $this->ago($download['at']))
                ->description($download['due']
                    ? sprintf('Son indirmenin üzerinden %d günden fazla geçti; yedeği bilgisayarınıza indirin.', BackupPolicy::DOWNLOAD_WARNING_DAYS)
                    : 'Sunucu dışı kopya güncel')
                ->color($download['due'] ? 'warning' : 'success')
                ->url(Backups::getUrl())
                ->extraAttributes(['data-test' => $download['due'] ? 'ozet-yedek-uyarisi' : 'ozet-yedek-indirme']),
            Stat::make('Çöp kutusu', (string) $data['trash'])
                ->description('Silinen ve geri yüklenebilen kayıt')
                ->url(Trash::getUrl())
                ->extraAttributes(['data-test' => 'ozet-cop-kutusu']),
            Stat::make('Anonimleştirme', $anonymization['last_run'] === null ? 'Henüz çalışmadı' : $this->ago($anonymization['last_run']))
                ->description($anonymization['failed'] ?? sprintf('Süresi dolan katılımcı: %d', $anonymization['due']))
                ->color($anonymization['failed'] !== null ? 'danger' : ($anonymization['due'] > 0 ? 'warning' : 'gray'))
                ->extraAttributes(['data-test' => 'ozet-anonimlestirme']),
        ];
    }

    private function ago(string $at): string
    {
        /** @var CarbonImmutable $date */
        $date = CarbonImmutable::parse($at)->locale('tr');

        return $date->diffForHumans();
    }
}
