<?php

declare(strict_types=1);

namespace Tests\Support\Filament\TestArticles\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Content\CreateDraftFromPdfAction;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;
use Tests\Support\Filament\TestArticles\TestArticleResource;

class ListTestArticles extends ListRecords
{
    #[\Override]
    protected static string $resource = TestArticleResource::class;

    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make(),
            CreateDraftFromPdfAction::make()->contentType(ContentType::Makale)->attachPdf(),
        ];
    }
}
