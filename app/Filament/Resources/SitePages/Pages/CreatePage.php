<?php

declare(strict_types=1);

namespace App\Filament\Resources\SitePages\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\SitePages\PageResource;
use Filament\Actions\Action;

/**
 * Panelden yalnızca genel sayfa oluşturulur (şablon alanı formda yoktur, model varsayılanı "genel"); sistem
 * sayfaları tohumla ve veri aktarımıyla bir kez gelir (K-C7-03).
 */
class CreatePage extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = PageResource::class;

    protected function getCreateFormAction(): Action
    {
        return parent::getCreateFormAction()->extraAttributes(['data-test' => 'sayfa-olustur']);
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}
