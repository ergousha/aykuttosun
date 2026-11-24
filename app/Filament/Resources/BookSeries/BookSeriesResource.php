<?php

declare(strict_types=1);

namespace App\Filament\Resources\BookSeries;

use App\Filament\Content\ContentResource;
use App\Filament\Content\ContentTable;
use App\Filament\Content\PublicationFields;
use App\Filament\NavigationGroup;
use App\Filament\Resources\BookSeries\Pages\CreateBookSeries;
use App\Filament\Resources\BookSeries\Pages\EditBookSeries;
use App\Filament\Resources\BookSeries\Pages\ListBookSeries;
use App\Models\BookSeries;
use BackedEnum;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use UnitEnum;

/**
 * Külliyat › Seriler (İG §4.5, plan §6). Görünür eseri olmayan seri sitede "Yakında" etiketiyle gösterilir;
 * sıralama /kitaplar sayfasındaki sıradır. Yetki: BookSeriesPolicy (eseri olan seri silinemez).
 */
class BookSeriesResource extends ContentResource
{
    #[\Override]
    protected static ?string $model = BookSeries::class;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedRectangleStack;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Collection;

    #[\Override]
    protected static ?string $navigationLabel = 'Seriler';

    #[\Override]
    protected static ?int $navigationSort = 10;

    #[\Override]
    protected static ?string $modelLabel = 'Seri';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Seriler';

    #[\Override]
    protected static ?string $slug = 'kulliyat-serileri';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Seri')
                ->schema([
                    TextInput::make('title')
                        ->label('Seri adı')
                        ->required()
                        ->maxLength(255)
                        ->extraInputAttributes(['data-test' => 'seri-adi']),
                    TextInput::make('slug')
                        ->label('Kısa ad')
                        ->helperText('Boş bırakılırsa seri adından üretilir; kaydedildikten sonra değişmez.')
                        ->maxLength(180),
                    Textarea::make('description')
                        ->label('Kısa açıklama')
                        ->helperText('Kitaplar sayfasında seri adının altında görünür (isteğe bağlı).')
                        ->rows(3)
                        ->maxLength(500),
                ]),
            PublicationFields::section(),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table, reorderModel: BookSeries::class)
            ->modifyQueryUsing(static fn (Builder $query): Builder => $query->withCount([
                'books',
                'books as visible_books_count' => static fn (Builder $books): Builder => $books->scopes(['visible']),
            ]))
            ->columns([
                TextColumn::make('title')->label('Seri adı')->searchable(),
                TextColumn::make('books_count')
                    ->label('Eser')
                    ->numeric(),
                TextColumn::make('visible_books_count')
                    ->label('Sitede')
                    ->badge()
                    ->color(static fn (int $state): string => $state === 0 ? 'warning' : 'success')
                    ->formatStateUsing(static fn (int $state): string => $state === 0 ? 'Yakında' : $state.' eser'),
                ContentTable::statusColumn(),
                ContentTable::publishedAtColumn(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBookSeries::route('/'),
            'create' => CreateBookSeries::route('/create'),
            'edit' => EditBookSeries::route('/{record}/edit'),
        ];
    }
}
