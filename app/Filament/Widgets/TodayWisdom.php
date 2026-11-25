<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Models\User;
use App\Support\DailyWisdom\DailyWisdom;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * Özet: bugün sitede yayında olan Günün Âyeti, Hadîs-i Şerîfi ve Sözü (İG §3; C1'in DailyWisdom çözümleyicisi).
 * 60 sn önbellekli. Editör ve Admin.
 */
class TodayWisdom extends StatsOverviewWidget
{
    /** Sayılar önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    #[\Override]
    protected static ?int $sort = 6;

    #[\Override]
    protected ?string $pollingInterval = null;

    #[\Override]
    protected ?string $heading = 'Bugün yayında';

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
        $stats = [];

        foreach ($this->items() as $item) {
            $stats[] = Stat::make($item['label'], $item['title'] ?? 'Kayıt yok')
                ->description($item['text'] ?? 'Bugün için atanmış veya havuzdan seçilen kayıt yok')
                ->color($item['title'] === null ? 'warning' : 'gray')
                ->extraAttributes(['data-test' => $item['test']]);
        }

        return $stats;
    }

    /**
     * @return list<array{label: string, title: string|null, text: string|null, test: string}>
     */
    private function items(): array
    {
        $daily = app(DailyWisdom::class);

        /** @var list<array{label: string, title: string|null, text: string|null, test: string}> */
        return Cache::remember('dashboard:d3:today-wisdom:'.$daily->today(), 60, static function () use ($daily): array {
            $wisdom = $daily->forDate();

            return [
                [
                    'label' => 'Günün Âyeti',
                    'title' => $wisdom->verse?->source_label,
                    'text' => $wisdom->verse === null ? null : Str::limit($wisdom->verse->text, 160),
                    'test' => 'ozet-gunun-ayeti',
                ],
                [
                    'label' => 'Günün Hadîs-i Şerîfi',
                    'title' => $wisdom->hadith?->source,
                    'text' => $wisdom->hadith === null ? null : Str::limit($wisdom->hadith->text, 160),
                    'test' => 'ozet-gunun-hadisi',
                ],
                [
                    'label' => 'Günün Sözü',
                    'title' => $wisdom->saying === null ? null : Str::limit($wisdom->saying->text, 60),
                    'text' => $wisdom->saying === null ? null : Str::limit($wisdom->saying->text, 160),
                    'test' => 'ozet-gunun-sozu',
                ],
            ];
        });
    }
}
