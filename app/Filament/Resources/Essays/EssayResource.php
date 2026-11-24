<?php

declare(strict_types=1);

namespace App\Filament\Resources\Essays;

use App\Filament\Resources\Essays\Pages\CreateEssay;
use App\Filament\Resources\Essays\Pages\EditEssay;
use App\Filament\Resources\Essays\Pages\ListEssays;
use App\Filament\Resources\Writings\WritingResource;
use App\Models\Essay;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/**
 * Yazılar › Denemeler (/panel/denemeler). Form, tablo ve işlemler: WritingResource.
 */
class EssayResource extends WritingResource
{
    #[\Override]
    protected static ?string $model = Essay::class;

    #[\Override]
    protected static ?string $modelLabel = 'Deneme';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Denemeler';

    #[\Override]
    protected static ?string $slug = 'denemeler';

    #[\Override]
    protected static ?int $navigationSort = 2;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedPencilSquare;

    public static function getPages(): array
    {
        return [
            'index' => ListEssays::route('/'),
            'create' => CreateEssay::route('/create'),
            'edit' => EditEssay::route('/{record}/edit'),
        ];
    }
}
