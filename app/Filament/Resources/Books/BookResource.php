<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books;

use App\Domain\Blocks\ContentBlocks;
use App\Domain\Kulliyat\BookSections;
use App\Domain\Kulliyat\SeriesNumbering;
use App\Domain\Media\MediaRole;
use App\Filament\Content\ContentResource;
use App\Filament\Content\ContentTable;
use App\Filament\Content\PublicationFields;
use App\Filament\Forms\Components\MediaPicker;
use App\Filament\NavigationGroup;
use App\Filament\Resources\Books\Pages\CreateBook;
use App\Filament\Resources\Books\Pages\EditBook;
use App\Filament\Resources\Books\Pages\EditBookSection;
use App\Filament\Resources\Books\Pages\ListBooks;
use App\Models\Book;
use App\Models\BookSeries;
use BackedEnum;
use Closure;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Components\View;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Külliyat › Eserler (İG §4.5, plan §6): seri ve seri sıra numarası (seri içinde benzersiz, sıradaki numara
 * önerilir), ad, alt başlık, kalıcı adres, kapak, tam metin PDF, isteğe bağlı ses, bölümlü gövde (içerik
 * blokları; H2 bölüm başlıkları içindekiler olur). Liste seriye göre süzülür ve seri içinde sürüklenerek
 * sıralanır (AuditedReordering). Yetki: BookPolicy (ContentPolicy).
 */
class BookResource extends ContentResource
{
    #[\Override]
    protected static ?string $model = Book::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookOpen;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Collection;

    #[\Override]
    protected static ?string $navigationLabel = 'Eserler';

    #[\Override]
    protected static ?int $navigationSort = 20;

    #[\Override]
    protected static ?string $modelLabel = 'Eser';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Eserler';

    #[\Override]
    protected static ?string $slug = 'eserler';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    /** @var array<string, string> sürüm geçmişindeki alan adları */
    public const array FIELD_LABELS = [
        'title' => 'Eser adı',
        'subtitle' => 'Alt başlık',
        'body' => 'Metin',
        'series_id' => 'Seri',
        'series_number' => 'Seri sıra no',
    ];

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Eser')
                ->schema([
                    Select::make('series_id')
                        ->label('Seri')
                        ->relationship('series', 'title', modifyQueryUsing: static fn (Builder $query): Builder => $query->scopes(['ordered']))
                        ->default(static fn (): ?int => self::defaultSeriesId())
                        ->required()
                        ->live()
                        ->afterStateUpdated(static function (Set $set, mixed $state, ?Book $record): void {
                            if (is_numeric($state) && (! $record instanceof Book || $record->series_id !== (int) $state)) {
                                $set('series_number', Book::nextNumberFor((int) $state));
                            }
                        })
                        ->helperText('Seri yayında değilse eser sitede görünmez.')
                        ->extraInputAttributes(['data-test' => 'eser-serisi']),
                    TextInput::make('series_number')
                        ->label('Seri sıra no')
                        ->integer()
                        ->minValue(SeriesNumbering::FIRST)
                        ->maxValue(SeriesNumbering::MAX)
                        ->required()
                        ->default(static fn (): int => Book::nextNumberFor(self::defaultSeriesId()))
                        ->rule(static fn (Get $get, ?Book $record): Closure => self::uniqueNumberRule($get('series_id'), $record))
                        ->helperText('Ör. "İrfan Risaleleri – 1". Seri içinde benzersizdir; sıradaki numara önerilir.')
                        ->extraInputAttributes(['data-test' => 'eser-sira-no']),
                    TextInput::make('title')
                        ->label('Eser adı')
                        ->required()
                        ->maxLength(255)
                        ->extraInputAttributes(['data-test' => 'eser-adi']),
                    TextInput::make('subtitle')
                        ->label('Alt başlık')
                        ->maxLength(255),
                    TextInput::make('slug')
                        ->label('Kısa ad (adres)')
                        ->prefix('/risale/')
                        ->helperText('Boş bırakılırsa eser adından üretilir; kaydedildikten sonra değişmez.')
                        ->maxLength(180),
                ])
                ->columns(2),
            Section::make('Dosyalar')
                ->description('Kapak kitaplar sayfasında ve okuyucuda; PDF "PDF olarak indir" düğmesinde; ses "Sesli Dinle" oynatıcısında görünür. Dosyası olmayan düğme sitede hiç gösterilmez.')
                ->schema([
                    MediaPicker::make('cover')->role(MediaRole::Cover)->label('Kapak görseli'),
                    MediaPicker::make('pdf')->role(MediaRole::Pdf)->label('Tam metin PDF'),
                    MediaPicker::make('audio')->role(MediaRole::Audio)->label('Sesli kitap / risale (isteğe bağlı)'),
                ])
                ->columns(3),
            PublicationFields::section(),
            Section::make('Bölümler')
                ->description('Metin bölüm bölüm düzenlenir; bölüm başlıkları okuyucudaki içindekiler listesini oluşturur. Yeni bölüm için üstteki "Bölüm ekle".')
                ->schema([
                    View::make('filament.kulliyat.eser-bolumleri')
                        ->viewData(static fn (?Book $record): array => self::sectionLinks($record)),
                ])
                ->visibleOn('edit'),
            ContentBlocks::make('body', sectionFootnotes: true)
                ->label('Metin')
                ->helperText('Bölüm başlığı, paragraf, maddeli liste, kaynaklı alıntı (âyet, hadis, kelâm-ı kibâr), beyit ve kapanış imzası. Kayıttan sonra metin bölüm bölüm düzenlenir.')
                ->visibleOn('create'),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table, reorderModel: Book::class)
            // Seri içinde sıralama: kayıtlar önce serinin sırasına göre gruplanır (sürükle-bırak seri içinde kalır).
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query
                ->with(['series', 'media.variants'])
                ->orderBy(BookSeries::withTrashed()->select('sort_order')->whereColumn('book_series.id', 'books.series_id')))
            ->columns([
                ImageColumn::make('cover')
                    ->label('Kapak')
                    // ImageColumn göreli yolu disk yolu sanar; medya adresi mutlak verilir.
                    ->state(static fn (Book $record): ?string => ($thumbnail = $record->firstMedia(MediaRole::Cover)?->thumbnailUrl()) === null ? null : url($thumbnail))
                    ->imageHeight(48),
                TextColumn::make('series.title')->label('Seri'),
                TextColumn::make('series_number')->label('No')->numeric(),
                TextColumn::make('title')
                    ->label('Eser adı')
                    ->description(static fn (Book $record): ?string => $record->subtitle)
                    ->searchable(['title', 'subtitle']),
                ContentTable::statusColumn(),
                ContentTable::publishedAtColumn(),
            ])
            ->filters([
                SelectFilter::make('series_id')
                    ->label('Seri')
                    ->relationship('series', 'title', static fn (Builder $query): Builder => $query->scopes(['ordered'])),
                ...ContentTable::filters(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBooks::route('/'),
            'create' => CreateBook::route('/create'),
            'edit' => EditBook::route('/{record}/edit'),
            'section' => EditBookSection::route('/{record}/bolumler/{section}'),
        ];
    }

    /**
     * Bölüm listesi görünümünün verisi (resources/views/filament/kulliyat/eser-bolumleri.blade.php).
     *
     * @return array{sections: list<array{title: string|null, blocks: list<array<string, mixed>>}>, urls: list<string>}
     */
    public static function sectionLinks(?Book $record): array
    {
        if (! $record instanceof Book) {
            return ['sections' => [], 'urls' => []];
        }

        $sections = BookSections::split($record->body);

        return [
            'sections' => $sections,
            'urls' => array_map(static fn (int $index): string => self::getUrl('section', ['record' => $record, 'section' => $index]), array_keys($sections)),
        ];
    }

    public static function defaultSeriesId(): ?int
    {
        $id = BookSeries::query()->ordered()->value('id');

        return is_numeric($id) ? (int) $id : null;
    }

    /**
     * Seri sıra numarası seri içinde benzersiz (çöp kutusundakiler dahil, kaydın kendisi hariç).
     *
     * @return Closure(string, mixed, Closure): void
     */
    public static function uniqueNumberRule(mixed $seriesId, ?Book $record): Closure
    {
        return static function (string $attribute, mixed $value, Closure $fail) use ($seriesId, $record): void {
            if (! is_numeric($seriesId) || ! is_numeric($value)) {
                return;
            }

            if (! Book::numberIsAvailable((int) $seriesId, (int) $value, $record?->id)) {
                $fail('Bu seride '.(int) $value.' numaralı bir eser zaten var (çöp kutusundakiler dahil). Sıradaki boş numara: '.Book::nextNumberFor((int) $seriesId).'.');
            }
        };
    }
}
