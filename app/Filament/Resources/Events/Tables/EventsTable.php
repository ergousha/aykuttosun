<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Tables;

use App\Domain\Events\EventMedium;
use App\Domain\Events\RegistrationStatus;
use App\Filament\Content\ContentTable;
use App\Models\Event;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Etkinlikler tablosu (İG §4.7.1; K-D1-05): tarih (İstanbul), mecra, hesaplanan etkinlik durumu (Planlandı, Başvuruya
 * Açık, Kontenjan Doldu, İptal Edildi, Tamamlandı), onaylı/kontenjan ve bekleyen başvuru sayısı, yayın durumu. Zoom
 * bilgileri hiçbir kolonda yoktur (TG-APP-14). Yaklaşan / geçmiş arşiv ayrımı liste sayfasının sekmelerindedir.
 */
final class EventsTable
{
    public static function configure(Table $table): Table
    {
        return ContentTable::configure($table)
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->scopes(['withApprovedCount'])->withCount([
                'registrations as pending_registrations_count' => static fn (Builder $registrations): Builder => $registrations->where('status', RegistrationStatus::Pending->value),
            ]))
            ->columns([
                TextColumn::make('starts_at')
                    ->label('Tarih')
                    ->dateTime('d.m.Y H:i')
                    ->description(static fn (Event $record): string => $record->timeLabel()->weekday())
                    ->sortable(),
                TextColumn::make('title')
                    ->label('Etkinlik')
                    ->searchable()
                    ->description(static fn (Event $record): string => $record->placeName()),
                TextColumn::make('event_status')
                    ->label('Durum')
                    ->badge()
                    ->state(static fn (Event $record): mixed => $record->eventStatus()),
                TextColumn::make('approved_registrations_count')
                    ->label('Onaylı / kontenjan')
                    ->state(static fn (Event $record): string => $record->availability()->requiresRegistration()
                        ? $record->approvedCount().' / '.($record->capacity ?? '∞')
                        : '—'),
                TextColumn::make('pending_registrations_count')
                    ->label('Bekleyen')
                    ->badge()
                    ->color(static fn (mixed $state): string => (int) $state > 0 ? 'warning' : 'gray'),
                ContentTable::statusColumn(),
            ])
            ->filters([
                SelectFilter::make('medium')->label('Mecra')->options(EventMedium::options()),
                ...ContentTable::filters(),
            ])
            ->defaultSort('starts_at');
    }
}
