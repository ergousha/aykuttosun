<?php

declare(strict_types=1);

namespace App\Filament\Resources\Verses\Pages;

use App\Filament\Resources\Verses\VerseResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListVerses extends ListRecords
{
    #[\Override]
    protected static string $resource = VerseResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()];
    }
}
