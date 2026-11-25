<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Domain\Content\ContentType;
use App\Models\User;
use App\Support\Content\ContentModels;
use App\Support\Operations\DashboardData;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;

/**
 * Özet: yayın anı gelecekte olan (zamanlanmış) içerikler, en yakın önce (TG-APP-02, TG-APP-05). 60 sn önbellekli.
 */
class UpcomingScheduled extends TableWidget
{
    /** Sayılar önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    #[\Override]
    protected static ?int $sort = 4;

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->canManageContent();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Zamanlanmış yayınlar')
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->emptyStateHeading('Zamanlanmış içerik yok')
            ->extraAttributes(['data-test' => 'ozet-zamanlanmis'])
            ->recordUrl(fn (array $record): ?string => $this->editUrl((string) $record['type'], (int) $record['id']))
            ->columns([
                TextColumn::make('title')->label('İçerik')->wrap()->description(fn (array $record): string => (string) $record['type_label']),
                TextColumn::make('published_at')->label('Yayın anı')->dateTime('d.m.Y H:i'),
            ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        $rows = [];

        foreach (app(DashboardData::class)->scheduledItems() as $item) {
            $rows[$item['key']] = $item;
        }

        return $rows;
    }

    private function editUrl(string $type, int $id): ?string
    {
        $class = app(ContentModels::class)->classFor(ContentType::from($type));
        $resource = $class === null ? null : Filament::getModelResource($class);

        return $resource !== null && $resource::hasPage('edit') ? $resource::getUrl('edit', ['record' => $id]) : null;
    }
}
