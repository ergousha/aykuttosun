<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books\Pages;

use App\Filament\Resources\Books\Actions\CreateBookDraftFromPdfAction;
use App\Filament\Resources\Books\BookResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBooks extends ListRecords
{
    #[\Override]
    protected static string $resource = BookResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make(), CreateBookDraftFromPdfAction::make()];
    }
}
