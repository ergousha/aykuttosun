<?php

declare(strict_types=1);

namespace App\Filament\Resources\Poems;

use App\Domain\Content\ContentOrder;
use App\Domain\Media\MediaRole;
use App\Domain\Poetry\PoemCategory;
use App\Domain\Poetry\PoemParser;
use App\Filament\Content\ContentResource;
use App\Filament\Content\ContentTable;
use App\Filament\Content\PublicationFields;
use App\Filament\Forms\Components\MediaPicker;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Poems\Pages\CreatePoem;
use App\Filament\Resources\Poems\Pages\EditPoem;
use App\Filament\Resources\Poems\Pages\ListPoems;
use App\Models\Poem;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Group;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Yazılar › Şiirler (İG §4.3, TG-APP-10). Şiir metni düz bir metin alanıdır: satır sonları ve kıta boşlukları
 * olduğu gibi kalır (kayıtta yalnızca PoemParser normalleştirmesi: CRLF, satır başı/sonu boşlukları, art arda
 * boş satırlar). Alanın üstünde ayrıştırılan kıta ve mısra sayısı görünür. Yetki: PoemPolicy (ContentPolicy).
 */
class PoemResource extends ContentResource
{
    /** Panel "Sürüm geçmişi" alan adları. */
    public const array FIELD_LABELS = [
        'category' => 'Bölüm',
        'body' => 'Şiir metni',
        'signature' => 'Yazar imzası',
        'written_at' => 'Yazılış tarihi',
    ];

    #[\Override]
    protected static ?string $model = Poem::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedMusicalNote;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Writings;

    #[\Override]
    protected static ?int $navigationSort = 30;

    #[\Override]
    protected static ?string $modelLabel = 'Şiir';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Şiirler';

    #[\Override]
    protected static ?string $slug = 'siirler';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Group::make([
                Section::make('Şiir')->schema([
                    Select::make('category')
                        ->label('Bölüm')
                        ->options(PoemCategory::class)
                        ->default(PoemCategory::Siir)
                        ->required()
                        ->native(false)
                        ->helperText('Eserin sitede hangi sekmede görüneceğini belirler: Şiirler veya Nutuklar ve Hikmetler Divânı (Nutuklar / Hikmetler).')
                        ->extraAttributes(['data-test' => 'siir-bolumu']),
                    TextInput::make('title')
                        ->label('Başlık')
                        ->required()
                        ->maxLength(255)
                        ->validationMessages(['required' => 'Şiirin başlığını yazın.'])
                        ->extraInputAttributes(['data-test' => 'siir-basligi']),
                    TextInput::make('slug')
                        ->label('Kalıcı adres')
                        ->prefix('/siir/')
                        ->maxLength(180)
                        ->helperText('Boş bırakılırsa başlıktan üretilir. Yayımlanmış bir şiirin adresi başlık değişince değişmez.'),
                    self::bodyField(),
                    Textarea::make('signature')
                        ->label('Yazar imzası')
                        ->rows(2)
                        ->maxLength(255)
                        ->placeholder("Aykut TOSUN\n16.11.2026")
                        ->helperText('Şiirin altında, son kıta olarak görünür. Birden çok satır olabilir (ad, tarih, mahlas).')
                        ->extraInputAttributes(['data-test' => 'siir-imzasi']),
                    DatePicker::make('written_at')
                        ->label('Yazılış tarihi')
                        ->displayFormat('d.m.Y')
                        ->helperText('İsteğe bağlı. Girilirse şiir sayfasında ve listede tarih olarak görünür.'),
                ]),
            ])->columnSpan(['lg' => 2]),
            Group::make([
                PublicationFields::section()->columns(1),
                Section::make('Ses ve PDF')->schema([
                    MediaPicker::make('audio')
                        ->role(MediaRole::Audio)
                        ->label('Ses kaydı')
                        ->helperText('Seçilirse şiir sayfasında "Sesli Dinle" oynatıcısı, listede kulaklık simgesi görünür.'),
                    MediaPicker::make('pdf')
                        ->role(MediaRole::Pdf)
                        ->label('PDF dosyası')
                        ->helperText('Seçilirse şiir sayfasında "PDF olarak indir" düğmesi görünür.'),
                ]),
            ])->columnSpan(['lg' => 1]),
        ])->columns(['lg' => 3]);
    }

    /**
     * Şiir metni: satır sonları korunur; alanın üstünde ayrıştırılan kıta/mısra sayısı (alandan çıkınca ve
     * kaydedince güncellenir).
     */
    public static function bodyField(): Textarea
    {
        return Textarea::make('body')
            ->label('Şiir metni')
            ->required()
            ->rows(22)
            ->autosize()
            ->live(onBlur: true)
            ->hint(static fn (?string $state): string => PoemParser::parse($state)->summary())
            ->hintIcon(Heroicon::OutlinedQueueList)
            ->helperText('Her satır bir mısradır; kıtaları bir boş satırla ayırın. Satır sonları ve kıta boşlukları sitede aynen görünür; satır başı/sonu boşlukları ve art arda boş satırlar kayıtta sadeleşir.')
            ->rule(static fn (): Closure => static function (string $attribute, mixed $value, Closure $fail): void {
                if (PoemParser::parse(is_string($value) ? $value : '')->isEmpty()) {
                    $fail('Şiir metnini yazın.');
                }
            })
            ->validationMessages(['required' => 'Şiir metnini yazın.'])
            ->extraInputAttributes([
                'data-test' => 'siir-metni-alani',
                'spellcheck' => 'false',
                'style' => 'font-family: ui-monospace, SFMono-Regular, Menlo, Consolas, "Liberation Mono", monospace; line-height: 1.7; tab-size: 4;',
            ]);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table, reorderModel: Poem::class)
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->with('media'))
            ->columns([
                TextColumn::make('title')
                    ->label('Başlık')
                    ->searchable()
                    ->description(static fn (Poem $record): string => $record->poem()->summary()),
                TextColumn::make('category')
                    ->label('Bölüm')
                    ->badge()
                    ->formatStateUsing(static fn (PoemCategory $state): string => $state->singularLabel())
                    ->color(static fn (PoemCategory $state): string => $state->badgeColor()),
                IconColumn::make('has_audio')
                    ->label('Ses')
                    ->state(static fn (Poem $record): bool => $record->hasMediaFor(MediaRole::Audio))
                    ->boolean()
                    ->trueIcon(Heroicon::OutlinedSpeakerWave)
                    ->falseIcon(Heroicon::OutlinedMinus)
                    ->falseColor('gray'),
                ContentTable::statusColumn(),
                TextColumn::make('written_at')
                    ->label('Yazılış tarihi')
                    ->date('d.m.Y')
                    ->placeholder('—')
                    ->sortable(),
                ContentTable::publishedAtColumn(),
            ])
            ->defaultSort(static fn (Builder $query): Builder => $query->scopes(['siteOrdered']))
            ->reorderRecordsTriggerAction(static fn (Action $action): Action => $action->tooltip(
                static fn (): ?string => Poem::listOrder() === ContentOrder::Date
                    ? 'Sürükle-bırak sırası "Sitede sıralama: elle" seçiliyken sitede geçerli olur.'
                    : null,
            ))
            ->filters([
                ...ContentTable::filters(),
                SelectFilter::make('category')
                    ->label('Bölüm')
                    ->options(PoemCategory::class),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPoems::route('/'),
            'create' => CreatePoem::route('/create'),
            'edit' => EditPoem::route('/{record}/edit'),
        ];
    }
}
