<?php

declare(strict_types=1);

namespace App\Filament\Resources\Sayings\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\Sayings\SayingResource;

class CreateSaying extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = SayingResource::class;
}
