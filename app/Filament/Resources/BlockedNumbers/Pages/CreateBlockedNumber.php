<?php

declare(strict_types=1);

namespace App\Filament\Resources\BlockedNumbers\Pages;

use App\Filament\Resources\BlockedNumbers\BlockedNumberResource;
use Filament\Resources\Pages\CreateRecord;

class CreateBlockedNumber extends CreateRecord
{
    #[\Override]
    protected static string $resource = BlockedNumberResource::class;
}
