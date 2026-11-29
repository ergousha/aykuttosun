<?php

declare(strict_types=1);

namespace App\Filament\Resources\BookSeries\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\BookSeries\BookSeriesResource;

class CreateBookSeries extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = BookSeriesResource::class;
}
