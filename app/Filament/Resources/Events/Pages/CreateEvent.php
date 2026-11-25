<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\Events\EventResource;
use Illuminate\Database\Eloquent\Model;

class CreateEvent extends CreateContentRecord
{
    use MapsEventErrors;

    #[\Override]
    protected static string $resource = EventResource::class;

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        return $this->mapEventErrors(fn (): Model => parent::handleRecordCreation($data));
    }
}
