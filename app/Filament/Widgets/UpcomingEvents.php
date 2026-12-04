<?php

declare(strict_types=1);

namespace App\Filament\Widgets;

use App\Models\Event;
use App\Models\User;
use App\Support\Operations\DashboardData;
use Filament\Facades\Filament;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;
use Illuminate\Support\Facades\Auth;

/**
 * Özet: yaklaşan etkinlikler, onaylı katılımcı / kontenjan ve onay bekleyen başvuru (TG-APP-05, İG §3). 60 sn
 * önbellekli (DashboardData). Editör ve Admin.
 */
class UpcomingEvents extends TableWidget
{
    /** Sayılar önbellekte; sayfayla birlikte çizilir (ayrı, eşzamanlı Livewire istekleri yok; K-D3-06). */
    #[\Override]
    protected static ?bool $isLazyLoaded = false;

    #[\Override]
    protected static ?int $sort = 3;

    #[\Override]
    protected int|string|array $columnSpan = 'full';

    public static function canView(): bool
    {
        $user = Auth::user();

        return $user instanceof User && $user->canManageContent();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Yaklaşan etkinlikler')
            ->records(fn (): array => $this->rows())
            ->paginated(false)
            ->emptyStateHeading('Yaklaşan etkinlik yok')
            ->extraAttributes(['data-test' => 'ozet-yaklasan-etkinlikler'])
            ->recordUrl(fn (array $record): ?string => $this->editUrl((int) $record['id']))
            ->columns([
                TextColumn::make('title')->label('Etkinlik')->wrap()
                    ->description(fn (array $record): string => $record['cancelled'] ? 'İptal edildi' : (string) $record['status']),
                TextColumn::make('starts_at')->label('Tarih')->dateTime('d.m.Y H:i'),
                TextColumn::make('approved_summary')->label('Onaylı'),
                TextColumn::make('pending')->label('Bekleyen')->badge()
                    ->color(static fn (int $state): string => $state > 0 ? 'warning' : 'gray'),
                TextColumn::make('email_summary')->label('E-posta (Gönderildi / Bekleyen / Hata)')
                    ->badge()
                    ->color(static fn (array $record): string => $record['email_failed'] > 0 ? 'danger' : ($record['email_queued'] > 0 ? 'warning' : 'gray')),
            ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        $rows = [];

        foreach (app(DashboardData::class)->upcomingEvents() as $event) {
            $hasEmails = ($event['email_sent'] + $event['email_queued'] + $event['email_failed']) > 0;
            $rows[$event['key']] = [
                ...$event,
                'approved_summary' => $event['registration_required']
                    ? (string) $event['approved']
                    : 'Açık etkinlik',
                'email_summary' => $event['registration_required'] || $hasEmails
                    ? sprintf('%d / %d / %d', $event['email_sent'], $event['email_queued'], $event['email_failed'])
                    : '—',
            ];
        }

        return $rows;
    }

    private function editUrl(int $id): ?string
    {
        $resource = Filament::getModelResource(Event::class);

        return $resource !== null && $resource::hasPage('edit') ? $resource::getUrl('edit', ['record' => $id]) : null;
    }
}
