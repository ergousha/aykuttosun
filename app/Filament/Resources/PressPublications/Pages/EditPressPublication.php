<?php

declare(strict_types=1);

namespace App\Filament\Resources\PressPublications\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\PressPublications\PressPublicationResource;
use Filament\Actions\Action;

class EditPressPublication extends EditContentRecord
{
    #[\Override]
    protected static string $resource = PressPublicationResource::class;

    /**
     * @return array<Action>
     */
    #[\Override]
    protected function getHeaderActions(): array
    {
        $actions = array_map(
            static fn (Action $action): Action => $action instanceof RevisionHistoryAction ? $action->fieldLabels(PressPublicationResource::FIELD_LABELS) : $action,
            parent::getHeaderActions(),
        );

        return [PreviewAction::make()->previewType(ContentType::Basinda), ...$actions];
    }

    #[\Override]
    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->extraAttributes(['data-test' => 'basinda-kaydet']);
    }
}
