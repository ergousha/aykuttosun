<?php

declare(strict_types=1);

namespace Tests\Support\Filament\TestArticles;

use App\Domain\Blocks\ContentBlocks;
use App\Filament\Content\ContentResource;
use App\Filament\Content\ContentTable;
use App\Filament\Content\PublicationFields;
use App\Filament\NavigationGroup;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Schema;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Tests\Support\Filament\TestArticles\Pages\CreateTestArticle;
use Tests\Support\Filament\TestArticles\Pages\EditTestArticle;
use Tests\Support\Filament\TestArticles\Pages\ListTestArticles;
use Tests\Support\Models\TestArticle;
use UnitEnum;

/**
 * YALNIZCA TEST: panel içerik kitinin (K-C0-04) eksiksiz bir kaynakta kullanımı. Dalga C modülleri aynı kalıbı
 * izler. Panelde kayıtlı değildir; testler TestArticlePanel::register() ile ekler.
 */
class TestArticleResource extends ContentResource
{
    #[\Override]
    protected static ?string $model = TestArticle::class;

    #[\Override]
    protected static string|UnitEnum|null $navigationGroup = NavigationGroup::Writings;

    #[\Override]
    protected static ?string $modelLabel = 'Test makalesi';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Test makaleleri';

    #[\Override]
    protected static ?string $slug = 'test-makaleleri';

    #[\Override]
    protected static ?string $recordTitleAttribute = 'title';

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            TextInput::make('title')->label('Başlık')->required()->maxLength(255),
            PublicationFields::section(),
            ContentBlocks::make('body'),
        ])->columns(1);
    }

    public static function table(Table $table): Table
    {
        return ContentTable::configure($table, reorderModel: TestArticle::class)
            ->columns([
                TextColumn::make('title')->label('Başlık')->searchable(),
                ContentTable::statusColumn(),
                ContentTable::publishedAtColumn(),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListTestArticles::route('/'),
            'create' => CreateTestArticle::route('/create'),
            'edit' => EditTestArticle::route('/{record}/edit'),
        ];
    }
}
