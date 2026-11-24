<?php

declare(strict_types=1);

namespace App\Filament\Resources\TalkSeries\Pages;

use App\Filament\Resources\TalkSeries\TalkSeriesResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListTalkSeries extends ListRecords
{
    #[\Override]
    protected static string $resource = TalkSeriesResource::class;

    protected function getHeaderActions(): array
    {
        return [CreateAction::make()->extraAttributes(['data-test' => 'sohbet-yeni'])];
    }
}
