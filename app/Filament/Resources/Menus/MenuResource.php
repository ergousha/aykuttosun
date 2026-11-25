<?php

declare(strict_types=1);

namespace App\Filament\Resources\Menus;

use App\Filament\NavigationGroup;
use App\Filament\Resources\Menus\Pages\CreateMenu;
use App\Filament\Resources\Menus\Pages\EditMenu;
use App\Filament\Resources\Menus\Pages\ListMenus;
use App\Filament\Resources\Menus\Schemas\MenuForm;
use App\Filament\Resources\Menus\Tables\MenusTable;
use App\Filament\Support\GlobalSearchInMenuOrder;
use App\Models\Menu;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use UnitEnum;

/**
 * Site › Menüler (TG-APP-20, İG 6): masaüstü üst menü, mobil yan menü, mobil alt çubuk ve sayfa altı.
 * Öğeler sürükle-bırak ile sıralanır; yan menüde grup başlığı + alt bağlantılar. Yalnızca Admin (MenuPolicy).
 */
class MenuResource extends Resource
{
    use GlobalSearchInMenuOrder;

    #[\Override]
    protected static ?string $model = Menu::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBars3;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Site;

    #[\Override]
    protected static ?int $navigationSort = 20;

    #[\Override]
    protected static ?string $modelLabel = 'Menü';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Menüler';

    #[\Override]
    protected static ?string $slug = 'menuler';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'name';

    public static function form(Schema $schema): Schema
    {
        return MenuForm::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return MenusTable::configure($table);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMenus::route('/'),
            'create' => CreateMenu::route('/create'),
            'edit' => EditMenu::route('/{record}/edit'),
        ];
    }
}
