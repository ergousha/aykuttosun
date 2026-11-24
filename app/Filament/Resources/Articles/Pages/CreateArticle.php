<?php

declare(strict_types=1);

namespace App\Filament\Resources\Articles\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use App\Filament\Resources\Articles\ArticleResource;

class CreateArticle extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = ArticleResource::class;
}
