<?php

declare(strict_types=1);

namespace App\Filament\Resources\Verses\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\Verses\VerseResource;

class CreateVerse extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = VerseResource::class;
}
