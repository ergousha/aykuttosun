<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\Books\BookResource;

class CreateBook extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = BookResource::class;
}
