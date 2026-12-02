<?php

declare(strict_types=1);

namespace App\Filament\Content\Pages;

use App\Filament\Content\Concerns\MapsPublicationErrors;
use App\Filament\Content\PublicationFields;
use App\Filament\Content\RevisionHistoryAction;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\ForceDeleteAction;
use Filament\Actions\RestoreAction;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

/**
 * İçerik kaynaklarının düzenleme sayfası tabanı (K-C0-04): yayın kuralı ihlali alanın altında görünür; üst
 * işlemler "Sürüm geçmişi" (TG-APP-04), çöp kutusuna at, geri yükle ve (yalnızca Admin) kalıcı sil.
 * Modül önizlemeyi başa ekler:
 *
 *     protected function getHeaderActions(): array
 *     {
 *         return [PreviewAction::make()->previewType(ContentType::Makale), ...parent::getHeaderActions()];
 *     }
 */
abstract class EditContentRecord extends EditRecord
{
    use MapsPublicationErrors;

    /**
     * @return array<Action>
     */
    protected function getHeaderActions(): array
    {
        return [
            RevisionHistoryAction::make(),
            DeleteAction::make()->extraAttributes(['data-test' => 'icerik-sil']),
            RestoreAction::make()->extraAttributes(['data-test' => 'icerik-geri-yukle']),
            ForceDeleteAction::make()->extraAttributes(['data-test' => 'icerik-kalici-sil']),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        return $this->mapPublicationErrors(fn (): Model => parent::handleRecordUpdate($record, $data));
    }

    /**
     * Formda alanı olmayan büyük kolonlar Livewire durumuna (tarayıcıya giden anlık görüntüye) konmaz: arama metni
     * hiçbir formda yoktur; formda düzenlenmeyen gövde (ör. bölüm bölüm düzenlenen eser) alt sınıfta eklenir
     * (K-CD-11). Kaydetme yalnızca form alanlarını yazdığı için atılan kolonlar değişmez.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function mutateFormDataBeforeFill(array $data): array
    {
        foreach ($this->attributesNotInForm() as $attribute) {
            unset($data[$attribute]);
        }

        // Panelde fiilî yayın durumu gösterilir (tarihi gelmiş Zamanlanmış → Yayında): liste tablosuyla tutarlılık.
        if (array_key_exists('status', $data)) {
            $data['status'] = PublicationFields::effectiveStatus($this->getRecord())->value;
        }

        return $data;
    }

    /**
     * @return list<string>
     */
    protected function attributesNotInForm(): array
    {
        return ['search_text'];
    }

    /**
     * Kısa adres (HasTurkishSlug) ile yayın durumu ve tarihi (PublicationStateMachine) kayıtta normalleştirilebilir;
     * alanlar yenilenir ki editör kaydedilen gerçek değerleri hemen görsün (K-CD-10).
     */
    protected function afterSave(): void
    {
        $attributes = $this->getRecord()->getAttributes();
        $fields = array_values(array_intersect(['slug', 'status', 'published_at'], array_keys($attributes)));

        if ($fields !== []) {
            $this->refreshFormData($fields);
        }
    }
}
