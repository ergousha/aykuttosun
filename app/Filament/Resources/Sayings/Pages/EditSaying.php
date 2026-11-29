<?php

declare(strict_types=1);

namespace App\Filament\Resources\Sayings\Pages;

use App\Domain\Content\ContentType;
use App\Domain\DailyWisdom\WisdomKind;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\DailyWisdom\AssignToCalendarAction;
use App\Filament\Resources\Sayings\SayingResource;
use Filament\Actions\Action;

class EditSaying extends EditContentRecord
{
    #[\Override]
    protected static string $resource = SayingResource::class;

    protected function getHeaderActions(): array
    {
        $actions = array_map(static fn (Action $action): Action => $action instanceof RevisionHistoryAction
            ? $action->fieldLabels(['text' => 'Söz'])
            : $action, parent::getHeaderActions());

        return [
            PreviewAction::make()->previewType(ContentType::Soz),
            AssignToCalendarAction::make(WisdomKind::Saying),
            ...$actions,
        ];
    }
}
