<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Exceptions\ZoomException;
use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\Events\EventResource;
use App\Models\Event;
use App\Support\Zoom\ZoomConfig;
use App\Support\Zoom\ZoomMeetingProvisioner;
use Filament\Notifications\Notification;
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

    protected function afterCreate(): void
    {
        $record = $this->getRecord();

        if (! $record instanceof Event || ! $record->isApiEmbeddedZoom() || $record->zoom_external_id !== null) {
            return;
        }

        $config = app(ZoomConfig::class);

        if (! $config->isEnabled() || ! $config->hasOAuthCredentials()) {
            return;
        }

        try {
            app(ZoomMeetingProvisioner::class)->provision($record);
            Notification::make()
                ->success()
                ->title('Zoom toplantısı oluşturuldu')
                ->body("Toplantı güvenlik bayraklarıyla Zoom'a bağlandı (Kimlik: {$record->zoom_external_id}).")
                ->send();
        } catch (ZoomException $exception) {
            Notification::make()
                ->warning()
                ->title('Etkinlik kaydedildi ancak Zoom toplantısı oluşturulamadı')
                ->body($exception->getMessage())
                ->send();
        }
    }
}
