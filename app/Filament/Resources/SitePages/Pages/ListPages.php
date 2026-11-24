<?php

declare(strict_types=1);

namespace App\Filament\Resources\SitePages\Pages;

use App\Filament\Resources\SitePages\PageResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListPages extends ListRecords
{
    #[\Override]
    protected static string $resource = PageResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()->label('Yeni sayfa')->extraAttributes(['data-test' => 'sayfa-ekle']),
        ];
    }
}
