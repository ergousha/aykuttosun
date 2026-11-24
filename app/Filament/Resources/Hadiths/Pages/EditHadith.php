<?php

declare(strict_types=1);

namespace App\Filament\Resources\Hadiths\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\Hadiths\HadithResource;
use Filament\Actions\Action;

class EditHadith extends EditContentRecord
{
    #[\Override]
    protected static string $resource = HadithResource::class;

    protected function getHeaderActions(): array
    {
        $actions = array_map(static fn (Action $action): Action => $action instanceof RevisionHistoryAction
            ? $action->fieldLabels(['intro' => 'Giriş', 'text' => 'Hadis metni', 'source' => 'Kaynak'])
            : $action, parent::getHeaderActions());

        return [PreviewAction::make()->previewType(ContentType::Hadis), ...$actions];
    }
}
