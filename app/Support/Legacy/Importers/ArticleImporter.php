<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\LegacyType;
use App\Models\Article;

/**
 * @extends WritingImporter<Article>
 */
final class ArticleImporter extends WritingImporter
{
    public function type(): LegacyType
    {
        return LegacyType::Article;
    }

    protected function modelClass(): string
    {
        return Article::class;
    }

    protected function dataKey(): string
    {
        return 'makaleler';
    }

    protected function pathPrefix(): string
    {
        return '/makale/';
    }
}
