<?php

declare(strict_types=1);

namespace App\Filament\Resources\Participants\Pages;

use App\Filament\Resources\Participants\ParticipantActions;
use App\Filament\Resources\Participants\ParticipantResource;
use Filament\Resources\Pages\ViewRecord;

class ViewParticipant extends ViewRecord
{
    #[\Override]
    protected static string $resource = ParticipantResource::class;

    protected function getHeaderActions(): array
    {
        return [ParticipantActions::export(), ParticipantActions::erase()];
    }
}
