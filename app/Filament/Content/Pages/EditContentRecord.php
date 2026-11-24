<?php

declare(strict_types=1);

namespace App\Filament\Content\Pages;

use App\Filament\Content\Concerns\MapsPublicationErrors;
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
}
