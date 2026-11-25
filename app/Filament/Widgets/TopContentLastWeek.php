<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Filament\Pages\Statistics;
use App\Models\User;
use App\Support\Operations\DashboardData;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;

/**
 * Özet: son 7 günün en çok okunan içerikleri (TG-APP-25). 60 sn önbellekli; ayrıntı Yönetim › İstatistikler.
 */
class TopContentLastWeek extends TableWidget
{
    /** Sayılar önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    #[\Override]
    protected static ?int $sort = 5;

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->canManageContent();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Son 7 günde en çok okunanlar')
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->emptyStateHeading('Bu hafta henüz okunma yok')
            ->extraAttributes(['data-test' => 'ozet-en-cok-okunanlar'])
            ->headerActions([
                Action::make('statistics')->label('İstatistikler')->link()->url(Statistics::getUrl()),
            ])
            ->columns([
                TextColumn::make('title')->label('İçerik')->wrap()->description(fn (array $record): string => (string) $record['type_label']),
                TextColumn::make('views')->label('Okunma')->alignEnd(),
            ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        $rows = [];

        foreach (app(DashboardData::class)->topContent() as $row) {
            $rows[$row['key']] = $row;
        }

        return $rows;
    }
}
