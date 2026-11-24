<?php

declare(strict_types=1);

namespace App\Filament\Resources\Poems\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\Poems\PoemResource;
use Filament\Actions\Action;

class CreatePoem extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = PoemResource::class;

    #[\Override]
    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->extraAttributes(['data-test' => 'siir-kaydet']);
    }
}
