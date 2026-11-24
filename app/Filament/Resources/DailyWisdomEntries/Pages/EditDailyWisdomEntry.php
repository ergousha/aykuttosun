<?php

declare(strict_types=1);

namespace App\Filament\Resources\DailyWisdomEntries\Pages;

use App\Filament\Resources\DailyWisdomEntries\DailyWisdomEntryResource;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditDailyWisdomEntry extends EditRecord
{
    #[\Override]
    protected static string $resource = DailyWisdomEntryResource::class;

    protected function getHeaderActions(): array
    {
        return [DeleteAction::make()];
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
