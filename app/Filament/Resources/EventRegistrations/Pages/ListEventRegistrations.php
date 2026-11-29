<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventRegistrations\Pages;

use App\Filament\Resources\EventRegistrations\EventRegistrationResource;
use App\Filament\Resources\EventRegistrations\RegistrationActions;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListEventRegistrations extends ListRecords
{
    #[\Override]
    protected static string $resource = EventRegistrationResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Elle kayıt ekle')->extraAttributes(['data-test' => 'basvuru-elle-ekle']),
            RegistrationActions::export(),
        ];
    }
}
