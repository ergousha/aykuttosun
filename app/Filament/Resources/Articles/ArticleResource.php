<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles;

use App\Filament\Resources\Articles\Pages\CreateArticle;
use App\Filament\Resources\Articles\Pages\EditArticle;
use App\Filament\Resources\Articles\Pages\ListArticles;
use App\Filament\Resources\Writings\WritingResource;
use App\Models\Article;
use BackedEnum;
use Filament\Support\Icons\Heroicon;

/**
 * Yazılar › Makaleler (/panel/makaleler). Form, tablo ve işlemler: WritingResource.
 */
class ArticleResource extends WritingResource
{
    #[\Override]
    protected static ?string $model = Article::class;

    #[\Override]
    protected static ?string $modelLabel = 'Makale';

    #[\Override]
    protected static ?string $pluralModelLabel = 'Makaleler';

    #[\Override]
    protected static ?string $slug = 'makaleler';

    #[\Override]
    protected static ?int $navigationSort = 1;

    #[\Override]
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    public static function getPages(): array
    {
        return [
            'index' => ListArticles::route('/'),
            'create' => CreateArticle::route('/create'),
            'edit' => EditArticle::route('/{record}/edit'),
        ];
    }
}
