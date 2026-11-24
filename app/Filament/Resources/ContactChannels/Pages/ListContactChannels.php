<?php

declare(strict_types=1);

namespace App\Filament\Resources\ContactChannels\Pages;

use App\Filament\Resources\ContactChannels\ContactChannelResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListContactChannels extends ListRecords
{
    #[\Override]
    protected static string $resource = ContactChannelResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->extraAttributes(['data-test' => 'contact-channel-create']),
        ];
    }
}
