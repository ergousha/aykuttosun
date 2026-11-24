<?php

declare(strict_types=1);

namespace App\Filament\Resources\Writings;

use App\Domain\Blocks\ContentBlocks;
use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Filament\Content\ContentResource;
use App\Filament\Content\ContentTable;
use App\Filament\Content\PublicationFields;
use App\Filament\Forms\Components\MediaPicker;
use App\Filament\NavigationGroup;
use App\Models\Writing;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use UnitEnum;

/**
 * Makale ve deneme ekranlarının ortak tabanı (C2, panel menüsü Yazılar › Makaleler, Denemeler). Alt sınıf modeli,
 * etiketleri ve sayfaları verir; form, tablo ve işlemler aynıdır (K-C0-04 kiti).
 */
abstract class WritingResource extends ContentResource
{
    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Writings;

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    /**
     * @return class-string<Writing>
     */
    public static function writingModel(): string
    {
        /** @var class-string<Writing> */
        return static::getModel();
    }

    public static function contentType(): ContentType
    {
        return static::writingModel()::contentType();
    }

    public static function form(Schema $schema): Schema
    {
        $type = static::contentType();

        return $schema->components([
            Section::make($type->label())
                ->schema([
                    TextInput::make('title')
                        ->label('Başlık')
                        ->required()
                        ->maxLength(255)
                        ->columnSpanFull()
                        ->extraInputAttributes(['data-test' => 'yazi-baslik']),
                    TextInput::make('slug')
                        ->label('Kısa adres')
                        ->prefix(static::writingModel()::readerPathPrefix().'/')
                        ->maxLength(180)
                        ->helperText('Boş bırakılırsa başlıktan oluşur (Türkçe harfler sadeleşir). Yayımlandıktan sonra değiştirilirse eski bağlantı çalışmaz.')
                        ->extraInputAttributes(['data-test' => 'yazi-kisa-adres']),
                    TextInput::make('subtitle')
                        ->label('Alt başlık')
                        ->maxLength(255)
                        ->helperText('İsteğe bağlı; metnin üstünde italik görünür.'),
                    DatePicker::make('signed_at')
                        ->label('Yayın / imza tarihi')
                        ->displayFormat('d.m.Y')
                        ->helperText('Yazının tarihi; başlığın altında ve tarih sıralamasında kullanılır. Boşsa yayın tarihi sıralamada kullanılır, sayfada tarih görünmez.')
                        ->extraInputAttributes(['data-test' => 'yazi-imza-tarihi']),
                    Textarea::make('excerpt')
                        ->label('Özet')
                        ->rows(3)
                        ->maxLength(500)
                        ->placeholder(static fn (?Model $record): ?string => $record instanceof Writing ? $record->auto_excerpt : null)
                        ->helperText('Boş bırakılırsa metnin başından otomatik oluşturulur (listelerde ve arama motorlarında görünür).')
                        ->columnSpanFull(),
                    TextEntry::make('reading_time')
                        ->label('Tahmini okuma süresi')
                        ->state(static fn (?Model $record): string => $record instanceof Writing ? $record->reading_time.' dk (200 kelime/dk)' : 'Kaydedince hesaplanır.'),
                ])
                ->columns(2),
            PublicationFields::section(),
            Section::make('Ses ve PDF')
                ->description('Ses dosyası eklenirse sayfada ve listede "Sesli Dinle" görünür; PDF eklenirse yazının sonunda "PDF olarak indir" düğmesi çıkar.')
                ->schema([
                    MediaPicker::make('audio')->role(MediaRole::Audio),
                    MediaPicker::make('pdf')->role(MediaRole::Pdf),
                ])
                ->columns(2),
            ContentBlocks::make('body')->extraAttributes(['data-test' => 'yazi-govde']),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table, reorderModel: static::writingModel())
            ->columns([
                TextColumn::make('title')
                    ->label('Başlık')
                    ->searchable(['title', 'slug'])
                    ->description(static fn (Writing $record): ?string => $record->subtitle)
                    ->wrap(),
                TextColumn::make('signed_at')
                    ->label('Tarih')
                    ->date('d.m.Y')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('reading_time')
                    ->label('Okuma')
                    ->suffix(' dk')
                    ->toggleable(isToggledHiddenByDefault: true),
                ContentTable::statusColumn(),
                ContentTable::publishedAtColumn(),
            ])
            // Panel listesi sitedeki sırayla açılır (tür ayarı: tarih veya elle sıra).
            ->defaultSort(static fn (Builder $query): Builder => $query->scopes(['siteOrdered']));
    }
}
