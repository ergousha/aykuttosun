<?php

declare(strict_types=1);

namespace App\Filament\Resources\Events\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\Events\Actions\CopyEventAction;
use App\Filament\Resources\Events\EventPanelExtensions;
use App\Filament\Resources\Events\EventResource;
use App\Filament\Resources\Events\Schemas\EventForm;
use App\Models\Event;
use Filament\Actions\Action;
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
        'capacity' => 'Kontenjan',
        'approval_mode' => 'Onay',
        'note_required' => 'Katılım notu zorunlu',
        'offers_continuation' => 'Devamlılık tercihi',
        'zoom_url' => 'Zoom bağlantısı',
        'zoom_meeting_id' => 'Toplantı kimliği',
        'zoom_passcode' => 'Toplantı şifresi',
        'joining_note' => 'Katılım notu',
        'cancelled_at' => 'İptal',
        'cancellation_note' => 'İptal açıklaması',
    ];

    #[\Override]
    protected static string $resource = EventResource::class;

    protected function getHeaderActions(): array
    {
        $actions = array_map(
            static fn (Action $action): Action => $action instanceof RevisionHistoryAction ? $action->fieldLabels(self::FIELD_LABELS) : $action,
            parent::getHeaderActions(),
        );

        return [
            PreviewAction::make()->previewType(ContentType::Etkinlik),
            CopyEventAction::make(),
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
        return $this->mapEventErrors(fn (): Model => parent::handleRecordUpdate($record, $data));
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->extraAttributes(['data-test' => 'etkinlik-kaydet']);
    }
}
