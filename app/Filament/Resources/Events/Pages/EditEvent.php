<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Domain\Content\ContentType;
use App\Domain\Events\EventMedium;
use App\Domain\Zoom\ZoomMode;
use App\Exceptions\ZoomException;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\Events\Actions\CopyEventAction;
use App\Filament\Resources\Events\EventPanelExtensions;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Schemas\EventForm;
use App\Models\Event;
use App\Support\Zoom\ZoomConfig;
use App\Support\Zoom\ZoomMeetingProvisioner;
use Carbon\CarbonImmutable;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Model;

/**
 * Etkinlik düzenleme: Önizle, Sonraki haftaya kopyala, Sürüm geçmişi, çöp kutusu; altta başvurular. D2'nin üst
 * işlemleri (ör. "Zoom bağlantısını gönder") EventPanelExtensions::eventHeaderActions ile eklenir.
 */
class EditEvent extends EditContentRecord
{
    use MapsEventErrors;

    /** Sürüm geçmişinde alan adları (özel alanların değeri hiçbir yerde gösterilmez; yalnızca "değişti"). */
    public const array FIELD_LABELS = [
        'summary' => 'Kısa açıklama',
        'description' => 'Açıklama',
        'talk_series_id' => 'Sohbet serisi',
        'medium' => 'Mecra',
        'location' => 'Yer',
        'public_url' => 'İzleme bağlantısı',
        'starts_at' => 'Başlangıç',
        'ends_at' => 'Bitiş',
        'registration_required' => 'Katılım talebi',
        'registration_opens_at' => 'Başvuruların açılışı',
        'registration_closes_at' => 'Son başvuru',
        'approval_mode' => 'Onay',
        'note_required' => 'Katılım notu zorunlu',
        'offers_continuation' => 'Devamlılık tercihi',
        'zoom_url' => 'Zoom bağlantısı',
        'zoom_meeting_id' => 'Toplantı kimliği',
        'zoom_passcode' => 'Toplantı şifresi',
        'zoom_mode' => 'Zoom katılım biçimi',
        'joining_note' => 'Katılım notu',
        'cancelled_at' => 'İptal',
        'cancellation_note' => 'İptal açıklaması',
    ];

    #[\Override]
    protected static string $resource = EventResource::class;

    private ?string $originalZoomTitle = null;

    private ?CarbonImmutable $originalZoomStartsAt = null;

    private ?CarbonImmutable $originalZoomEndsAt = null;

    private bool $wasCancelledBeforeSave = false;

    private bool $originalWasApiEmbedded = false;

    private ?string $originalZoomExternalId = null;

    private ?string $originalZoomUrl = null;

    private bool $clearedApiLinkOnModeSwitch = false;

    protected function getHeaderActions(): array
    {
        $actions = array_map(
            static fn (Action $action): Action => $action instanceof RevisionHistoryAction ? $action->fieldLabels(self::FIELD_LABELS) : $action,
            parent::getHeaderActions(),
        );

        return [
            PreviewAction::make()->previewType(ContentType::Etkinlik),
            CopyEventAction::make(),
            Action::make('zoom-esitle')
                ->label(static fn (Event $record): string => $record->zoom_external_id !== null ? 'Zoom Toplantısını Eşitle' : 'Zoom Toplantısı Oluştur')
                ->icon(Heroicon::OutlinedVideoCamera)
                ->color('gray')
                ->visible(static fn (Event $record): bool => $record->isApiEmbeddedZoom()
                    && ! $record->isCancelled()
                    && app(ZoomConfig::class)->isEnabled()
                    && app(ZoomConfig::class)->hasOAuthCredentials())
                ->extraAttributes(['data-test' => 'etkinlik-zoom-esitle'])
                ->action(static function (Event $record): void {
                    try {
                        $provisioner = app(ZoomMeetingProvisioner::class);

                        if ($record->zoom_external_id === null) {
                            $provisioner->provision($record);
                            Notification::make()->success()->title('Zoom toplantısı oluşturuldu')->send();
                        } else {
                            $provisioner->syncSchedule($record);
                            Notification::make()->success()->title('Zoom toplantısı eşitlendi')->send();
                        }
                    } catch (ZoomException $exception) {
                        Notification::make()->danger()->title('Zoom eşitleme başarısız')->body($exception->getMessage())->send();
                    }
                }),
            ...app(EventPanelExtensions::class)->eventHeaderActionsFor(),
            ...$actions,
        ];
    }

    /**
     * Özel alanlar modelde #[Hidden]'dır (toArray dışı, TG-APP-14); form doldurulurken yalnızca onları görebilen
     * kullanıcıya açıkça eklenir. Görmeyen kullanıcının formunda bölüm gizlidir ve kaydetme bu alanlara dokunmaz.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        $data = parent::mutateFormDataBeforeFill($data);
        $record = $this->getRecord();

        if ($record instanceof Event && EventForm::canSeeJoinDetails($record)) {
            foreach (Event::PRIVATE_ATTRIBUTES as $attribute) {
                $data[$attribute] = $record->getAttribute($attribute);
            }
        }

        return $data;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        $this->clearedApiLinkOnModeSwitch = false;

        if ($record instanceof Event) {
            $this->originalZoomTitle = $record->title;
            $this->originalZoomStartsAt = $record->starts_at;
            $this->originalZoomEndsAt = $record->ends_at;
            $this->wasCancelledBeforeSave = $record->isCancelled();
            $this->originalWasApiEmbedded = $record->isApiEmbeddedZoom();
            $this->originalZoomExternalId = $record->zoom_external_id;
            $this->originalZoomUrl = $record->zoom_url;

            if ($this->originalWasApiEmbedded) {
                $rawMedium = $data['medium'] ?? $record->medium;
                $rawMode = $data['zoom_mode'] ?? $record->zoom_mode;
                $nextMedium = $rawMedium instanceof EventMedium ? $rawMedium : EventMedium::tryFrom(is_string($rawMedium) ? $rawMedium : '');
                $nextMode = $rawMode instanceof ZoomMode ? $rawMode : ZoomMode::tryFrom(is_string($rawMode) ? $rawMode : '');
                $leavingApiEmbedded = $nextMedium !== EventMedium::Zoom || $nextMode !== ZoomMode::ApiEmbedded;

                if ($leavingApiEmbedded) {
                    $data['zoom_external_id'] = null;
                    $data['zoom_settings_synced_at'] = null;

                    if ($nextMedium === EventMedium::Zoom && $nextMode === ZoomMode::ManualShared) {
                        $submittedUrl = is_string($data['zoom_url'] ?? null) ? trim($data['zoom_url']) : '';

                        if ($submittedUrl === '' || $submittedUrl === trim((string) $this->originalZoomUrl)) {
                            $data['zoom_url'] = null;
                            $data['zoom_meeting_id'] = null;
                            $data['zoom_passcode'] = null;
                            $this->clearedApiLinkOnModeSwitch = true;
                        }
                    }
                }
            }
        }

        return $this->mapEventErrors(fn (): Model => parent::handleRecordUpdate($record, $data));
    }

    protected function afterSave(): void
    {
        $record = $this->getRecord();

        if (! $record instanceof Event) {
            return;
        }

        $provisioner = app(ZoomMeetingProvisioner::class);

        if ($this->originalWasApiEmbedded && ! $record->isApiEmbeddedZoom()) {
            $deleteFailed = false;

            if ($this->originalZoomExternalId !== null) {
                try {
                    $provisioner->deleteExternalMeeting($this->originalZoomExternalId);
                } catch (ZoomException $exception) {
                    $deleteFailed = true;
                    Notification::make()
                        ->warning()
                        ->title('Etkinlik güncellendi ancak eski Zoom API toplantısı kaldırılamadı')
                        ->body($exception->getMessage())
                        ->send();
                }
            }

            if ($this->clearedApiLinkOnModeSwitch) {
                Notification::make()
                    ->warning()
                    ->title('Elle paylaşılan bağlantıya geçildi')
                    ->body('Önceki Zoom API toplantı bağlantısı (manuel onay gerektirir) temizlendi. Katılımcılar için yeni bir manuel Zoom bağlantısı girin.')
                    ->send();
            } elseif (! $deleteFailed && $this->originalZoomExternalId !== null) {
                Notification::make()
                    ->info()
                    ->title('Önceki Zoom API toplantısı kaldırıldı')
                    ->body("Bağlı Zoom toplantısı ({$this->originalZoomExternalId}) temizlendi.")
                    ->send();
            }

            return;
        }

        if (! $record->isApiEmbeddedZoom()) {
            return;
        }

        $config = app(ZoomConfig::class);

        if (! $config->isEnabled() || ! $config->hasOAuthCredentials()) {
            if ($record->zoom_external_id === null && ! $record->isCancelled()) {
                Notification::make()
                    ->warning()
                    ->title('Etkinlik kaydedildi ancak Zoom toplantısı oluşturulmadı')
                    ->body('Site içi gömülü oda kipi seçili ancak Zoom API etkin veya yapılandırılmış değil (Site › Zoom Ayarları).')
                    ->send();
            }

            return;
        }

        try {
            if ($record->zoom_external_id === null && ! $record->isCancelled()) {
                $provisioner->provision($record);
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

                return;
            }

            if ($record->zoom_external_id === null) {
                return;
            }

            if ($record->isCancelled() && ! $this->wasCancelledBeforeSave) {
                $deletedExternalId = $record->zoom_external_id;
                $provisioner->handleCancellation($record);
                Notification::make()
                    ->info()
                    ->title('Zoom toplantısı iptal edildi')
                    ->body("Bağlı Zoom toplantısı ({$deletedExternalId}) kaldırıldı.")
                    ->send();

                return;
            }

            $scheduleOrTitleChanged = $this->originalZoomTitle !== $record->title
                || $this->originalZoomStartsAt?->toIso8601String() !== $record->starts_at->toIso8601String()
                || $this->originalZoomEndsAt?->toIso8601String() !== $record->ends_at?->toIso8601String();

            if ($scheduleOrTitleChanged && ! $record->isCancelled()) {
                $provisioner->syncSchedule($record);
                Notification::make()
                    ->success()
                    ->title('Zoom toplantı saati eşitlendi')
                    ->send();
            }
        } catch (ZoomException $exception) {
            Notification::make()
                ->warning()
                ->title('Etkinlik güncellendi ancak Zoom senkronizasyonu başarısız oldu')
                ->body($exception->getMessage())
                ->send();
        }
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->extraAttributes(['data-test' => 'etkinlik-kaydet']);
    }
}
