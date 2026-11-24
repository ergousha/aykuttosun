<?php

declare(strict_types=1);

namespace App\Filament\Resources\Poems\Pages;

use App\Filament\Resources\Poems\PoemResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPoems extends ListRecords
{
    #[\Override]
    protected static string $resource = PoemResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Yeni şiir')->extraAttributes(['data-test' => 'siir-ekle']),
        ];
    }
}
