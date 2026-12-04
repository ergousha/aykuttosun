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
            Notification::make()
                ->warning()
                ->title('Etkinlik kaydedildi ancak Zoom toplantısı oluşturulmadı')
                ->body('Site içi gömülü oda kipi seçili ancak Zoom API etkin veya yapılandırılmış değil (Site › Zoom Ayarları).')
                ->send();

            return;
        }

        try {
            app(ZoomMeetingProvisioner::class)->provision($record);
            $body = $record->zoom_settings_synced_at !== null
                ? "Toplantı güvenlik bayraklarıyla Zoom'a bağlandı (Kimlik: {$record->zoom_external_id})."
                : "Toplantı oluşturuldu (Kimlik: {$record->zoom_external_id}) ancak güvenlik ayarlarının takip eşitlemesi tamamlanamadı; üstteki 'Zoom Toplantısını Eşitle' ile yeniden deneyebilirsiniz.";

            Notification::make()
                ->success()
                ->title('Zoom toplantısı oluşturuldu')
                ->body($body)
                ->send();

            if (! $config->hasSdkCredentials()) {
                Notification::make()
                    ->warning()
                    ->title('Meeting SDK anahtarları eksik')
                    ->body('Site içi gömülü odanın açılabilmesi için Site › Zoom Ayarları ekranından SDK Client ID ve Secret bilgilerini tanımlayın.')
                    ->send();
            }
        } catch (ZoomException $exception) {
            Notification::make()
                ->warning()
                ->title('Etkinlik kaydedildi ancak Zoom toplantısı oluşturulamadı')
                ->body($exception->getMessage())
                ->send();
        }
    }
}
