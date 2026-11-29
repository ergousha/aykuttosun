<?php

declare(strict_types=1);

namespace App\Filament\Resources\Writings\Pages;

use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Resources\Writings\WritingResource;
use Filament\Actions\Action;

/**
 * Makale/deneme düzenleme: Önizle (TG-APP-03), Sürüm geçmişi (TG-APP-04), çöp kutusu işlemleri (K-C0-04).
 */
abstract class EditWriting extends EditContentRecord
{
    protected function getHeaderActions(): array
    {
        /** @var class-string<WritingResource> $resource */
        $resource = static::getResource();

        return [PreviewAction::make()->previewType($resource::contentType()), ...parent::getHeaderActions()];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->extraAttributes(['data-test' => 'yazi-kaydet']);
    }
}
