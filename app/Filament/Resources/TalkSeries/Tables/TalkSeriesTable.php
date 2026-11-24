<?php

declare(strict_types=1);

namespace App\Filament\Resources\TalkSeries\Tables;

use App\Filament\Content\ContentTable;
use App\Models\TalkSeries;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Seriler tablosu: elle sıralama (sitedeki kart sırası; denetim kaydı ve önbellek yenilemesi, K-BD-04), durum,
 * çöp kutusu süzgeci ve işlemleri (K-C0-04).
 */
class TalkSeriesTable
{
    public static function configure(Table $table): Table
    {
        return ContentTable::configure($table, reorderModel: TalkSeries::class)
            ->columns([
                TextColumn::make('title')
                    ->label('Başlık')
                    ->searchable()
                    ->description(static fn (TalkSeries $record): string => $record->path()),
                IconColumn::make('playlist')
                    ->label('Oynatma listesi')
                    ->boolean()
                    ->state(static fn (TalkSeries $record): bool => $record->hasPlaylist()),
                IconColumn::make('podcast')
                    ->label('Podcast')
                    ->boolean()
                    ->state(static fn (TalkSeries $record): bool => $record->hasPodcast()),
                ContentTable::statusColumn(),
                ContentTable::publishedAtColumn(),
            ]);
    }
}
