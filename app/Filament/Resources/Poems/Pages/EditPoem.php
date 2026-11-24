<?php

declare(strict_types=1);

namespace App\Filament\Resources\Poems\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\Poems\PoemResource;
use Filament\Actions\Action;

class EditPoem extends EditContentRecord
{
    #[\Override]
    protected static string $resource = PoemResource::class;

    /**
     * @return array<Action>
     */
    #[\Override]
    protected function getHeaderActions(): array
    {
        $actions = array_map(
            static fn (Action $action): Action => $action instanceof RevisionHistoryAction ? $action->fieldLabels(PoemResource::FIELD_LABELS) : $action,
            parent::getHeaderActions(),
        );

        return [PreviewAction::make()->previewType(ContentType::Siir), ...$actions];
    }

    #[\Override]
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->extraAttributes(['data-test' => 'siir-kaydet']);
    }
}
