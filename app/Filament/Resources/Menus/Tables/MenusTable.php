<?php

declare(strict_types=1);

namespace App\Filament\Resources\Menus\Tables;

use App\Domain\Site\MenuLocation;
use App\Filament\Resources\Menus\MenuResource;
use App\Models\Menu;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

class MenusTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->paginated(false)
            ->defaultSort('id')
            ->columns([
                TextColumn::make('name')->label('Ad'),
                TextColumn::make('location')
                    ->label('Konum')
                    ->badge()
                    ->formatStateUsing(fn (MenuLocation $state): string => $state->getLabel()),
                TextColumn::make('items_count')->label('Öğe sayısı')->counts('items'),
                TextColumn::make('updated_at')->label('Son değişiklik')->since(),
            ])
            ->recordUrl(fn (Menu $record): string => MenuResource::getUrl('edit', ['record' => $record]))
            ->recordActions([
                EditAction::make()->extraAttributes(['data-test' => 'menu-edit']),
            ]);
    }
}
