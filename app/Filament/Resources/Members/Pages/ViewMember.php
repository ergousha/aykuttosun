<?php

declare(strict_types=1);

namespace App\Filament\Resources\Members\Pages;

use App\Filament\Resources\Members\MemberActions;
use App\Filament\Resources\Members\MemberResource;
use Filament\Resources\Pages\ViewRecord;

class ViewMember extends ViewRecord
{
    #[\Override]
    protected static string $resource = MemberResource::class;

    protected function getHeaderActions(): array
    {
        return [
            MemberActions::block(),
            MemberActions::unblock(),
            MemberActions::export(),
            MemberActions::erase(),
        ];
    }
}
