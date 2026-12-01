<?php

declare(strict_types=1);

namespace App\Filament\Widgets\Statistics;

use App\Support\Statistics\ContentStatsReport;
use App\Support\Statistics\StatsRow;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Number;

/**
 * İstatistik ekranı: bir grubun en çok okunan / dinlenen içerikleri (İG §8: yazılar, şiirler, risaleler ve
 * sesli dinlenenler). Grup: ContentStatsReport::GROUPS anahtarı (TopContentTable::make(['group' => 'yazilar'])).
 */
class TopContentTable extends TableWidget
{
    use ReadsStatsPeriod;

    /** Sayılar önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    public const int LIMIT = 10;

    #[\Override]
    protected static bool $isDiscovered = false;

    public string $group = 'yazilar';

    public function table(Table $table): Table
    {
        [$heading, , $metric] = ContentStatsReport::GROUPS[$this->group] ?? ContentStatsReport::GROUPS['yazilar'];

        return $table
            ->heading($heading)
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->emptyStateHeading('Bu dönemde kayıt yok')
            ->emptyStateDescription($metric === 'likes' ? 'Ziyaretçiler sözleri beğendikçe burada görünür.' : 'Ziyaretçiler içerik açtıkça burada görünür.')
            ->extraAttributes(['data-test' => 'istatistik-'.str_replace('_', '-', $this->group)])
            ->columns([
                TextColumn::make('rank')->label('#')->width('3rem'),
                TextColumn::make('title')
                    ->label('İçerik')
                    ->description(fn (array $record): string => $record['type_label'])
                    ->wrap(),
                TextColumn::make($metric)
                    ->label(match ($metric) {
                        'listens' => 'Dinlenme',
                        'likes' => 'Beğeni',
                        default => 'Okunma',
                    })
                    ->alignEnd()
                    ->formatStateUsing(static fn (int $state): string => (string) Number::format($state, locale: 'tr')),
            ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        $rows = [];

        foreach (app(ContentStatsReport::class)->topForGroup($this->group, $this->period(), self::LIMIT) as $index => $row) {
            $rows[$row->key()] = [
                'key' => $row->key(),
                'rank' => $index + 1,
                'title' => $this->title($row),
                'type_label' => $row->type->label(),
                'views' => $row->views,
                'listens' => $row->listens,
                'likes' => $row->likes,
            ];
        }

        return $rows;
    }

    private function title(StatsRow $row): string
    {
        return match (true) {
            $row->missing => $row->title,
            $row->trashed => $row->title.' (çöp kutusunda)',
            default => $row->title,
        };
    }
}
