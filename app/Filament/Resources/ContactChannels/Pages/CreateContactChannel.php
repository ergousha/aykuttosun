<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContactChannels\Pages;

use App\Filament\Resources\ContactChannels\ContactChannelResource;
use Filament\Resources\Pages\CreateRecord;

class CreateContactChannel extends CreateRecord
{
    #[\Override]
    protected static string $resource = ContactChannelResource::class;

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('index');
    }
}
