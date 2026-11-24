<?php

declare(strict_types=1);

namespace Tests\Support\Filament\TestArticles\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use Tests\Support\Filament\TestArticles\TestArticleResource;

class EditTestArticle extends EditContentRecord
{
    #[\Override]
    protected static string $resource = TestArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [PreviewAction::make()->previewType(ContentType::Makale), ...parent::getHeaderActions()];
    }
}
