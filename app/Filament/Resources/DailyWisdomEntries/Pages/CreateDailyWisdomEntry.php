<?php

declare(strict_types=1);

namespace App\Filament\Resources\DailyWisdomEntries\Pages;

use App\Filament\Resources\DailyWisdomEntries\DailyWisdomEntryResource;
use Filament\Resources\Pages\CreateRecord;

class CreateDailyWisdomEntry extends CreateRecord
{
    #[\Override]
    protected static string $resource = DailyWisdomEntryResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
