<?php

declare(strict_types=1);

namespace App\Filament\Resources\Essays\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\Essays\EssayResource;

class CreateEssay extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = EssayResource::class;
}
