<?php

declare(strict_types=1);

namespace Tests\Support\Filament\TestArticles\Pages;

use App\Filament\Content\Pages\CreateContentRecord;
use Tests\Support\Filament\TestArticles\TestArticleResource;

class CreateTestArticle extends CreateContentRecord
{
    #[\Override]
    protected static string $resource = TestArticleResource::class;
}
