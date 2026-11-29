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
                TextColumn::make('seats')->label('Onaylı / kontenjan'),
                TextColumn::make('pending')->label('Bekleyen')->badge()
                    ->color(static fn (int $state): string => $state > 0 ? 'warning' : 'gray'),
                // Zoom bağlantısı mesajları (WhatsApp, D2): iletilemeyen varsa kırmızı (K-DE-04).
                TextColumn::make('whatsapp_summary')->label('WhatsApp (Zoom bağlantısı)')->badge()
                    ->placeholder('—')
                    ->color(fn (array $record): string => $this->whatsappColor($record))
                    ->extraAttributes(['data-test' => 'ozet-whatsapp']),
            ]);
    }

    /**
     * @return array<string, array<string, mixed>>
     */
    private function rows(): array
    {
        $rows = [];

        foreach (app(DashboardData::class)->upcomingEvents() as $event) {
            $rows[$event['key']] = [
                ...$event,
                'seats' => $event['registration_required']
                    ? $event['approved'].' / '.($event['capacity'] ?? 'sınırsız')
                    : 'Başvurusuz',
                'whatsapp_summary' => self::whatsappSummary($event['whatsapp']),
            ];
        }

        return $rows;
    }

    /**
     * @param  array{delivered: int, failed: int, in_progress: int, not_sent: int}|null  $whatsapp
     */
    public static function whatsappSummary(?array $whatsapp): ?string
    {
        if ($whatsapp === null) {
            return null;
        }

        $parts = ['İletildi '.$whatsapp['delivered']];

        if ($whatsapp['in_progress'] > 0) {
            $parts[] = 'Bekleyen '.$whatsapp['in_progress'];
        }

        $parts[] = 'İletilemedi '.$whatsapp['failed'];
        $parts[] = 'Gönderilmedi '.$whatsapp['not_sent'];

        return implode(' · ', $parts);
    }

    /**
     * @param  array<string, mixed>  $record
     */
    private function whatsappColor(array $record): string
    {
        $whatsapp = $record['whatsapp'] ?? null;

        if (! is_array($whatsapp)) {
            return 'gray';
        }

        return match (true) {
            ($whatsapp['failed'] ?? 0) > 0 => 'danger',
            ($whatsapp['not_sent'] ?? 0) > 0 || ($whatsapp['in_progress'] ?? 0) > 0 => 'warning',
            default => 'success',
        };
    }

    private function editUrl(int $id): ?string
    {
        $resource = Filament::getModelResource(Event::class);

        return $resource !== null && $resource::hasPage('edit') ? $resource::getUrl('edit', ['record' => $id]) : null;
    }
}
