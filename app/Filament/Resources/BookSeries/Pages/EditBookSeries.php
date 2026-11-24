<?php

declare(strict_types=1);

namespace App\Filament\Resources\BookSeries\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\BookSeries\BookSeriesResource;
use Filament\Actions\Action;

class EditBookSeries extends EditContentRecord
{
    #[\Override]
    protected static string $resource = BookSeriesResource::class;

    protected function getHeaderActions(): array
    {
        $actions = array_map(
            static fn (Action $action): Action => $action instanceof RevisionHistoryAction ? $action->fieldLabels(['title' => 'Seri adı', 'description' => 'Kısa açıklama']) : $action,
            parent::getHeaderActions(),
        );

        return [PreviewAction::make()->previewType(ContentType::KulliyatSerisi), ...$actions];
    }
}
