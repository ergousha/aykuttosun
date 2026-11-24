<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Pages;

use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Writings\Pages\ListWritings;

class ListArticles extends ListWritings
{
    #[\Override]
    protected static string $resource = ArticleResource::class;
}
