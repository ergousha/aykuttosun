<?php

declare(strict_types=1);

namespace App\Filament\Resources\ConsentTexts\Pages;

use App\Filament\Resources\ConsentTexts\ConsentTextResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListConsentTexts extends ListRecords
{
    #[\Override]
    protected static string $resource = ConsentTextResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Yeni sürüm aç')];
    }
}
