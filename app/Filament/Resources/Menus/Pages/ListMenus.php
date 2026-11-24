<?php

declare(strict_types=1);

namespace App\Filament\Resources\Menus\Pages;

use App\Domain\Site\MenuLocation;
use App\Filament\Resources\Menus\MenuResource;
use App\Models\Menu;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListMenus extends ListRecords
{
    #[\Override]
    protected static string $resource = MenuResource::class;

    protected function getHeaderActions(): array
    {
        return [
            // Her konumun tek menüsü vardır; tüm konumlar doluysa yeni menü eklenemez.
            CreateAction::make()
                ->visible(fn (): bool => Menu::query()->count() < count(MenuLocation::cases()))
                ->extraAttributes(['data-test' => 'menu-create']),
        ];
    }
}
