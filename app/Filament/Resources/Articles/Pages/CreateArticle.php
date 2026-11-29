<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Pages;

use App\Filament\Resources\Articles\ArticleResource;
use App\Filament\Resources\Writings\Pages\CreateWriting;

class CreateArticle extends CreateWriting
{
    #[\Override]
    protected static string $resource = ArticleResource::class;
}
