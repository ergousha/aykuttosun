<?php

declare(strict_types=1);

namespace App\Filament\Resources\EventRegistrations\Pages;

use App\Filament\Resources\EventRegistrations\EventRegistrationResource;
use App\Filament\Resources\EventRegistrations\RegistrationActions;
use App\Filament\Resources\EventRegistrations\RegistrationTable;
use App\Models\EventRegistration;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/**
 * Başvurunun kişi bilgilerini düzeltme (ör. hatalı numara); durum üstteki işlemlerle değişir. Anonim başvuru
 * düzenlenemez (EventRegistrationPolicy::update).
 */
class EditEventRegistration extends EditRecord
{
    #[\Override]
    protected static string $resource = EventRegistrationResource::class;

    public function getSubheading(): string|Htmlable|null
    {
        $record = $this->getRecord();

        if (! $record instanceof EventRegistration) {
            return null;
        }

        return implode(' · ', array_filter([
            $record->event->title,
            $record->status->getLabel(),
            RegistrationTable::history($record),
        ]));
    }

    protected function getHeaderActions(): array
    {
        return [
            ...RegistrationActions::statusActions(),
            RegistrationActions::transfer(),
            RegistrationActions::blockNumber(),
            DeleteAction::make(),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        try {
            return parent::handleRecordUpdate($record, $data);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['data.phone_e164' => 'Bu numara bu etkinliğe zaten kayıtlı.']);
        } catch (ValidationException $exception) {
            throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(static fn (array $messages, string $key): array => ['data.'.$key => $messages])->all());
        }
    }
}
