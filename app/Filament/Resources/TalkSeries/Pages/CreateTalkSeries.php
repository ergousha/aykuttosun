<?php

declare(strict_types=1);

namespace App\Filament\Resources\TalkSeries\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\TalkSeries\TalkSeriesResource;

class CreateTalkSeries extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = TalkSeriesResource::class;
}
