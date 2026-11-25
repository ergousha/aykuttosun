<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Content\ContentType;
use App\Models\User;
use App\Support\Content\ContentModels;
use App\Support\Operations\DashboardData;
use Filament\Facades\Filament;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;

/**
 * Özet: içerik sayıları (İG §3: risale, makale, deneme, şiir, söz, sohbet serisi; yayında + taslak/zamanlanmış) ve
 * onay bekleyen katılım talepleri (TG-APP-05). Sayılar 60 sn önbellekli (DashboardData). Editör ve Admin.
 */
class ContentOverview extends StatsOverviewWidget
{
    /** Sayılar önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    #[\Override]
    protected static ?int $sort = 1;

    #[\Override]
    protected ?string $pollingInterval = null;

    #[\Override]
    protected ?string $heading = 'İçerikler';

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
        $data = app(DashboardData::class);
        $stats = [];

        foreach ($data->contentCounts() as $type => $counts) {
            $parts = [];

            foreach (['draft' => 'taslak', 'scheduled' => 'zamanlanmış', 'archived' => 'arşiv'] as $key => $label) {
                if ($counts[$key] > 0) {
                    $parts[] = $counts[$key].' '.$label;
                }
            }

            $stat = Stat::make($counts['label'], (string) $counts['published'])
                ->description($parts === [] ? 'Yayında' : 'Yayında · '.implode(', ', $parts))
                ->extraAttributes(['data-test' => 'ozet-icerik-'.$type]);

            $url = $this->indexUrl(ContentType::from($type));

            $stats[] = $url === null ? $stat : $stat->url($url);
        }

        $pending = $data->pendingRegistrations();
        $stats[] = Stat::make('Onay bekleyen katılım talebi', (string) $pending)
            ->description($pending > 0 ? 'Yaklaşan etkinliklerde onayınızı bekliyor' : 'Bekleyen talep yok')
            ->color($pending > 0 ? 'warning' : 'gray')
            ->extraAttributes(['data-test' => 'ozet-bekleyen-basvuru']);

        return $stats;
    }

    private function indexUrl(ContentType $type): ?string
    {
        $class = app(ContentModels::class)->classFor($type);
        $resource = $class === null ? null : Filament::getModelResource($class);

        return $resource !== null && $resource::canViewAny() ? $resource::getUrl('index') : null;
    }
}
