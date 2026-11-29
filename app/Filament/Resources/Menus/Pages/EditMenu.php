<?php

declare(strict_types=1);

namespace App\Filament\Resources\Menus\Pages;

use App\Filament\Resources\Menus\MenuResource;
use App\Support\PageCache\PageCache;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Resources\Pages\EditRecord;

class EditMenu extends EditRecord
{
    #[\Override]
    protected static string $resource = MenuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('viewSite')
                ->label('Sitede gör')
                ->icon('heroicon-o-arrow-top-right-on-square')
                ->color('gray')
                ->url('/', shouldOpenInNewTab: true)
                ->extraAttributes(['data-test' => 'menu-view-site']),
            DeleteAction::make()->extraAttributes(['data-test' => 'menu-delete']),
        ];
    }

    /**
     * Öğeler ilişki tekrarlayıcısıyla kaydedilir; menünün kendisi değişmese de site önbelleği yenilenir.
     */
    protected function afterSave(): void
    {
        PageCache::bump();
    }
}
