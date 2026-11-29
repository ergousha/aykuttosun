<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventRegistrations\Pages;

use App\Filament\Resources\EventRegistrations\EventRegistrationResource;
use App\Filament\Resources\EventRegistrations\RegistrationForm;
use App\Models\Event;
use App\Models\User;
use Filament\Resources\Pages\CreateRecord;
use Filament\Schemas\Schema;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Elle kayıt (İG §4.7.3): telefonla veya yüz yüze ulaşan kişi; kaynak "Elle eklendi", rıza editör beyanıyla.
 */
class CreateEventRegistration extends CreateRecord
{
    #[\Override]
    protected static string $resource = EventRegistrationResource::class;

    public function form(Schema $schema): Schema
    {
        return $schema->components(RegistrationForm::manualFields(withEvent: true));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordCreation(array $data): Model
    {
        $event = Event::query()->find($data['event_id'] ?? null);

        if (! $event instanceof Event) {
            throw ValidationException::withMessages(['data.event_id' => 'Etkinlik seçin.']);
        }

        $user = auth()->user();

        return RegistrationForm::createManual($event, $data, $user instanceof User ? $user : null);
    }
}
