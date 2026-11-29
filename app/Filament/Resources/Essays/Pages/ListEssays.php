<?php

declare(strict_types=1);

namespace App\Filament\Resources\Essays\Pages;

use App\Filament\Resources\Essays\EssayResource;
use App\Filament\Resources\Writings\Pages\ListWritings;

class ListEssays extends ListWritings
{
    #[\Override]
    protected static string $resource = EssayResource::class;
}
