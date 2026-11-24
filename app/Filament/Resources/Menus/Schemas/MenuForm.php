<?php

declare(strict_types=1);

namespace App\Filament\Resources\Menus\Schemas;

use App\Domain\Site\MenuLinkType;
use App\Domain\Site\MenuLocation;
use App\Domain\Site\SiteIcon;
use App\Models\Menu;
use App\Rules\SafeLinkUrl;
use App\Support\Site\SiteRoutes;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TagsInput;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Illuminate\Validation\Rule;

/**
 * Menü formu: ad, konum ve iç içe, sürükle-bırak sıralanan öğeler. Yan menüde üst öğe bir "grup başlığı"
 * olabilir ve alt bağlantılar alır; alt çubukta her öğenin simgesi vardır (en fazla 4 öğe).
 */
class MenuForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make()
                    ->columns(2)
                    ->columnSpanFull()
                    ->schema([
                        TextInput::make('name')
                            ->label('Ad')
                            ->required()
                            ->maxLength(120)
                            ->extraInputAttributes(['data-test' => 'menu-name']),
                        Select::make('location')
                            ->label('Konum')
                            ->options(MenuLocation::class)
                            ->required()
                            ->native(false)
                            ->live()
                            ->disabledOn('edit')
                            ->rule(fn (?Menu $record) => Rule::unique('menus', 'location')->ignore($record?->getKey()))
                            ->validationMessages(['unique' => 'Bu konumun zaten bir menüsü var.'])
                            ->extraAttributes(['data-test' => 'menu-location']),
                    ]),
                Section::make('Öğeler')
                    ->description('Sürükleyerek sıralayın. Kapalı öğeler sitede gösterilmez.')
                    ->columnSpanFull()
                    ->schema([
                        self::itemsRepeater('rootItems', root: true),
                    ]),
            ]);
    }

    private static function itemsRepeater(string $name, bool $root): Repeater
    {
        $locationPath = $root ? '../../location' : '../../../../location';

        return Repeater::make($name)
            ->label($root ? 'Menü öğeleri' : 'Alt bağlantılar')
            ->relationship($name === 'rootItems' ? 'rootItems' : 'children')
            ->orderColumn('sort_order')
            ->reorderableWithDragAndDrop()
            ->collapsible()
            ->collapsed(fn (string $operation): bool => $operation === 'edit')
            ->cloneable(false)
            ->itemLabel(fn (array $state): string => self::itemLabel($state))
            ->addActionLabel($root ? 'Öğe ekle' : 'Alt bağlantı ekle')
            ->defaultItems(0)
            ->maxItems(fn (Get $get): ?int => $root ? self::location($get('location'))?->maxItems() : null)
            ->extraAttributes(['data-test' => $root ? 'menu-items' : 'menu-children'])
            ->schema([
                Grid::make(2)->schema([
                    TextInput::make('label')
                        ->label('Metin')
                        ->required()
                        ->maxLength(120)
                        ->live(onBlur: true)
                        ->extraInputAttributes(['data-test' => 'menu-item-label']),
                    Select::make('link_type')
                        ->label('Bağlantı türü')
                        ->options(fn (Get $get): array => self::linkTypeOptions($root && (self::location($get($locationPath))?->supportsChildren() ?? false)))
                        ->default(MenuLinkType::Url->value)
                        ->required()
                        ->native(false)
                        ->live()
                        ->extraAttributes(['data-test' => 'menu-item-link-type']),
                    TextInput::make('url')
                        ->label('Adres')
                        ->placeholder('/makaleler veya https://…')
                        ->maxLength(500)
                        ->rule(new SafeLinkUrl)
                        ->visible(fn (Get $get): bool => self::linkType($get('link_type')) === MenuLinkType::Url)
                        ->required(fn (Get $get): bool => self::linkType($get('link_type')) === MenuLinkType::Url)
                        ->extraInputAttributes(['data-test' => 'menu-item-url']),
                    Select::make('route_name')
                        ->label('Site sayfası')
                        ->options(fn (): array => app(SiteRoutes::class)->options())
                        ->searchable()
                        ->visible(fn (Get $get): bool => self::linkType($get('link_type')) === MenuLinkType::Route)
                        ->required(fn (Get $get): bool => self::linkType($get('link_type')) === MenuLinkType::Route)
                        ->extraAttributes(['data-test' => 'menu-item-route']),
                    Select::make('icon')
                        ->label('Simge')
                        ->options(SiteIcon::class)
                        ->native(false)
                        ->visible(fn (Get $get): bool => self::location($get($locationPath)) === MenuLocation::Tabbar)
                        ->required(fn (Get $get): bool => self::location($get($locationPath)) === MenuLocation::Tabbar)
                        ->extraAttributes(['data-test' => 'menu-item-icon']),
                    TagsInput::make('match_paths')
                        ->label('Etkin sayılacak diğer yollar')
                        ->placeholder('/makale')
                        ->helperText('Bu yollarla başlayan sayfalarda öğe seçili görünür (ör. "Yazılar" için /makale, /deneme).')
                        ->nestedRecursiveRules(['string', 'max:200', 'regex:/^\/[^\s]*$/'])
                        ->visible(fn (Get $get): bool => self::linkType($get('link_type')) !== MenuLinkType::Group)
                        ->extraAttributes(['data-test' => 'menu-item-match-paths']),
                    Toggle::make('opens_in_new_tab')
                        ->label('Yeni sekmede aç')
                        ->visible(fn (Get $get): bool => self::linkType($get('link_type')) === MenuLinkType::Url)
                        ->extraAttributes(['data-test' => 'menu-item-new-tab']),
                    Toggle::make('is_active')
                        ->label('Yayında')
                        ->default(true)
                        ->extraAttributes(['data-test' => 'menu-item-active']),
                ]),
                ...($root ? [
                    self::itemsRepeater('children', root: false)
                        ->visible(fn (Get $get): bool => self::location($get('../../location'))?->supportsChildren() ?? false),
                ] : []),
            ]);
    }

    /**
     * @return array<string, string>
     */
    private static function linkTypeOptions(bool $allowGroup): array
    {
        $options = [];

        foreach (MenuLinkType::cases() as $type) {
            if ($type !== MenuLinkType::Group || $allowGroup) {
                $options[$type->value] = $type->getLabel();
            }
        }

        return $options;
    }

    /**
     * @param  array<string, mixed>  $state
     */
    private static function itemLabel(array $state): string
    {
        $label = is_string($state['label'] ?? null) && $state['label'] !== '' ? $state['label'] : 'Yeni öğe';
        $active = ($state['is_active'] ?? true) !== false;

        return $active ? $label : $label.' (kapalı)';
    }

    private static function location(mixed $value): ?MenuLocation
    {
        return $value instanceof MenuLocation ? $value : MenuLocation::tryFrom(is_string($value) ? $value : '');
    }

    private static function linkType(mixed $value): ?MenuLinkType
    {
        return $value instanceof MenuLinkType ? $value : MenuLinkType::tryFrom(is_string($value) ? $value : '');
    }
}
