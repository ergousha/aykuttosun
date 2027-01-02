<?php

declare(strict_types=1);

namespace App\Filament\Resources\PressPublications;

use App\Domain\Blocks\ContentBlocks;
use App\Domain\Content\ContentOrder;
use App\Domain\Media\MediaRole;
use App\Domain\Press\PressMedium;
use App\Domain\Press\PressWorkType;
use App\Filament\Content\ContentResource;
use App\Filament\Content\ContentTable;
use App\Filament\Content\PublicationFields;
use App\Filament\Forms\Components\MediaPicker;
use App\Filament\NavigationGroup;
use App\Filament\Resources\PressPublications\Pages\CreatePressPublication;
use App\Filament\Resources\PressPublications\Pages\EditPressPublication;
use App\Filament\Resources\PressPublications\Pages\ListPressPublications;
use App\Models\PressPublication;
use App\Support\Site\LinkUrl;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Navigation\NavigationItem;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

use function Filament\Support\original_request;

/**
 * Yazılar › Basında Yayımlananlar (/panel/basinda-yayimlananlar; #127).
 *
 * Dergi ve gazetelerde yayımlanan çalışmalar: sol menüde Dergiler ve Gazeteler hızlı alt bağlantıları,
 * listede Tümü / Dergiler / Gazeteler sekmeleri. Yetki: PressPublicationPolicy (ContentPolicy).
 */
class PressPublicationResource extends ContentResource
{
    /** Panel "Sürüm geçmişi" alan adları. */
    public const array FIELD_LABELS = [
        'title' => 'Çalışmanın Başlığı',
        'medium' => 'Yayın Türü',
        'publication_name' => 'Dergi veya Gazetenin Adı',
        'published_on' => 'Yayın Tarihi',
        'issue_info' => 'Sayı / Sayfa No.',
        'work_type' => 'Çalışmanın Türü',
        'external_url' => 'Orijinal Yayın Bağlantısı',
        'excerpt' => 'Kısa özet',
        'body' => 'Çalışmanın Metni / Açıklama',
    ];

    #[\Override]
    protected static ?string $model = PressPublication::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedNewspaper;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Writings;

    #[\Override]
    protected static ?int $navigationSort = 50;

    #[\Override]
    protected static ?string $modelLabel = 'Basın Yayını';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Basında Yayımlananlar';

    #[\Override]
    protected static ?string $navigationLabel = 'Basında Yayımlananlar';

    #[\Override]
    protected static ?string $slug = 'basinda-yayimlananlar';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    /**
     * Sol menüde Yazılar altında "Basında Yayımlananlar" ve altında "Dergiler" / "Gazeteler" hızlı bağlantıları.
     *
     * @return array<NavigationItem>
     */
    #[\Override]
    public static function getNavigationItems(): array
    {
        if (! static::hasPage('index')) {
            return [];
        }

        $activeRoutePattern = static::getNavigationItemActiveRoutePattern();
        $indexRouteName = static::getRouteBaseName().'.index';

        return [
            NavigationItem::make(static::getNavigationLabel())
                ->key(static::class)
                ->group(static::getNavigationGroup())
                ->parentItem(static::getNavigationParentItem())
                ->icon(static::getNavigationIcon())
                ->activeIcon(static::getActiveNavigationIcon())
                ->activeWhen(static function () use ($activeRoutePattern, $indexRouteName): bool {
                    $request = original_request();

                    if (! $request->routeIs($activeRoutePattern)) {
                        return false;
                    }

                    if (! $request->routeIs($indexRouteName)) {
                        return true;
                    }

                    return ! in_array($request->query('tab'), [PressMedium::Magazine->value, PressMedium::Newspaper->value], true);
                })
                ->sort(static::getNavigationSort())
                ->url(static::getNavigationUrl())
                ->childItems([
                    NavigationItem::make(PressMedium::Magazine->pluralLabel())
                        ->key(static::class.':'.PressMedium::Magazine->value)
                        ->icon(Heroicon::OutlinedBookOpen)
                        ->activeWhen(static fn (): bool => original_request()->routeIs($indexRouteName)
                            && original_request()->query('tab') === PressMedium::Magazine->value)
                        ->sort(1)
                        ->url(static::getUrl('index', ['tab' => PressMedium::Magazine->value])),
                    NavigationItem::make(PressMedium::Newspaper->pluralLabel())
                        ->key(static::class.':'.PressMedium::Newspaper->value)
                        ->icon(Heroicon::OutlinedNewspaper)
                        ->activeWhen(static fn (): bool => original_request()->routeIs($indexRouteName)
                            && original_request()->query('tab') === PressMedium::Newspaper->value)
                        ->sort(2)
                        ->url(static::getUrl('index', ['tab' => PressMedium::Newspaper->value])),
                ]),
        ];
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Group::make([
                Section::make('Yayın Bilgileri')
                    ->schema([
                        TextInput::make('title')
                            ->label('Çalışmanın Başlığı')
                            ->placeholder('Yazının adı')
                            ->required()
                            ->maxLength(255)
                            ->columnSpanFull()
                            ->extraInputAttributes(['data-test' => 'basinda-baslik']),
                        TextInput::make('slug')
                            ->label('Kısa adres')
                            ->prefix(PressMedium::ALL_PATH.'/')
                            ->maxLength(180)
                            ->helperText('Boş bırakılırsa başlıktan oluşur (Türkçe harfler sadeleşir). Yayımlandıktan sonra değiştirilirse eski bağlantı çalışmaz.')
                            ->columnSpanFull()
                            ->extraInputAttributes(['data-test' => 'basinda-kisa-adres']),
                        Select::make('medium')
                            ->label('Yayın Türü')
                            ->options(PressMedium::class)
                            ->default(PressMedium::Magazine)
                            ->required()
                            ->native(false)
                            ->extraAttributes(['data-test' => 'basinda-yayin-turu']),
                        TextInput::make('publication_name')
                            ->label('Dergi veya Gazetenin Adı')
                            ->placeholder('Yayın adı')
                            ->required()
                            ->maxLength(255)
                            ->extraInputAttributes(['data-test' => 'basinda-yayin-adi']),
                        DatePicker::make('published_on')
                            ->label('Yayın Tarihi')
                            ->displayFormat('d.m.Y')
                            ->placeholder('GG.AA.YYYY')
                            ->required()
                            ->extraInputAttributes(['data-test' => 'basinda-yayin-tarihi']),
                        TextInput::make('issue_info')
                            ->label('Sayı / Sayfa No.')
                            ->placeholder('Sayı ve sayfa')
                            ->maxLength(120)
                            ->extraInputAttributes(['data-test' => 'basinda-sayi-sayfa']),
                        Select::make('work_type')
                            ->label('Çalışmanın Türü')
                            ->options(PressWorkType::class)
                            ->default(PressWorkType::Article)
                            ->required()
                            ->native(false)
                            ->extraAttributes(['data-test' => 'basinda-calisma-turu']),
                        TextInput::make('external_url')
                            ->label('Orijinal Yayın Bağlantısı')
                            ->placeholder('https://...')
                            ->maxLength(500)
                            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                                if (! is_string($value) || trim($value) === '') {
                                    return;
                                }

                                $trimmed = trim($value);

                                if (! LinkUrl::isSafe($trimmed) || preg_match('#^https?://#i', $trimmed) !== 1) {
                                    $fail('Geçerli bir http:// veya https:// bağlantısı girin.');
                                }
                            })
                            ->helperText('İsteğe bağlı; ziyaretçi sayfasında "Orijinal Yayına Git" düğmesiyle yeni sekmede açılır.')
                            ->extraInputAttributes(['data-test' => 'basinda-baglanti']),
                        Textarea::make('excerpt')
                            ->label('Kısa özet')
                            ->rows(2)
                            ->maxLength(500)
                            ->placeholder(static fn (?Model $record): ?string => $record instanceof PressPublication ? $record->auto_excerpt : null)
                            ->helperText('İsteğe bağlı; boş bırakılırsa metnin başından veya yayın künyesinden oluşturulur.')
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
                ContentBlocks::make('body')
                    ->label('Çalışmanın Metni / Açıklama')
                    ->helperText('İsteğe bağlı. Sadece yayın görseli, PDF dosyası veya orijinal yayın bağlantısı ile de kayıt oluşturabilirsiniz.')
                    ->extraAttributes(['data-test' => 'basinda-govde']),
            ])->columnSpan(['lg' => 2]),
            Group::make([
                PublicationFields::section()->columns(1),
                Section::make('Yayın Görseli ve PDF')
                    ->description('Dergi kapağı / gazete kupürü ve PDF yayın nüshası isteğe bağlıdır.')
                    ->schema([
                        MediaPicker::make('cover')
                            ->role(MediaRole::Cover)
                            ->label('Yayın Görseli')
                            ->helperText('Dergi kapağı veya gazete kupürü yükleyin (JPG / PNG / WebP).'),
                        MediaPicker::make('pdf')
                            ->role(MediaRole::Pdf)
                            ->label('PDF Dosyası')
                            ->helperText('Yayın nüshası yükleyin (PDF).'),
                    ]),
            ])->columnSpan(['lg' => 1]),
        ])->columns(['lg' => 3]);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table, reorderModel: PressPublication::class)
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('media'))
            ->columns([
                TextColumn::make('title')
                    ->label('Başlık')
                    ->searchable(['title', 'publication_name', 'slug'])
                    ->description(static fn (PressPublication $record): string => implode(' · ', array_filter([
                        $record->publication_name,
                        $record->issue_info,
                    ])))
                    ->wrap(),
                TextColumn::make('medium')
                    ->label('Yayın Türü')
                    ->badge()
                    ->formatStateUsing(static fn (PressMedium $state): string => $state->label())
                    ->color(static fn (PressMedium $state): string => $state->badgeColor()),
                TextColumn::make('work_type')
                    ->label('Çalışma Türü')
                    ->badge()
                    ->formatStateUsing(static fn (PressWorkType $state): string => $state->label())
                    ->color(static fn (PressWorkType $state): string => $state->badgeColor()),
                TextColumn::make('published_on')
                    ->label('Yayın Tarihi')
                    ->date('d.m.Y')
                    ->sortable(),
                IconColumn::make('has_pdf')
                    ->label('PDF')
                    ->state(static fn (PressPublication $record): bool => $record->hasMediaFor(MediaRole::Pdf))
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedDocumentArrowDown)
                    ->falseIcon(Heroicon::OutlinedMinus)
                    ->falseColor('gray')
                    ->toggleable(isToggledHiddenByDefault: true),
                ContentTable::statusColumn(),
                ContentTable::publishedAtColumn(),
            ])
            ->defaultSort(static fn (Builder $query): Builder => $query->scopes(['siteOrdered']))
            ->reorderRecordsTriggerAction(static fn (Action $action): Action => $action->tooltip(
                static fn (): ?string => PressPublication::listOrder() === ContentOrder::Date
                    ? 'Sürükle-bırak sırası "Sitede sıralama: elle" seçiliyken sitede geçerli olur.'
                    : null,
            ))
            ->filters([
                ...ContentTable::filters(),
                SelectFilter::make('medium')
                    ->label('Yayın Türü')
                    ->options(PressMedium::class),
                SelectFilter::make('work_type')
                    ->label('Çalışmanın Türü')
                    ->options(PressWorkType::class),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPressPublications::route('/'),
            'create' => CreatePressPublication::route('/create'),
            'edit' => EditPressPublication::route('/{record}/edit'),
        ];
    }
}
