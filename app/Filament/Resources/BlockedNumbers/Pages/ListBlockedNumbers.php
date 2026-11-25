<?php

declare(strict_types=1);

namespace App\Filament\Resources\BlockedNumbers\Pages;

use App\Filament\Resources\BlockedNumbers\BlockedNumberResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBlockedNumbers extends ListRecords
{
    #[\Override]
    protected static string $resource = BlockedNumberResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->label('Numara engelle')];
    }
}
