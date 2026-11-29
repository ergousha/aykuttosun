<?php

declare(strict_types=1);

namespace App\Filament\Resources\Hadiths\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\Hadiths\HadithResource;

class CreateHadith extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = HadithResource::class;
}
