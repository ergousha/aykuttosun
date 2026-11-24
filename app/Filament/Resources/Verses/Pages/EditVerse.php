<?php

declare(strict_types=1);

namespace App\Filament\Resources\Verses\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\Verses\VerseResource;
use Filament\Actions\Action;

class EditVerse extends EditContentRecord
{
    #[\Override]
    protected static string $resource = VerseResource::class;

    protected function getHeaderActions(): array
    {
        $actions = array_map(static fn (Action $action): Action => $action instanceof RevisionHistoryAction ? $action->fieldLabels([
            'text' => 'Meal',
            'arabic_text' => 'Arapça metin',
            'surah_name' => 'Sûre adı',
            'surah_number' => 'Sûre no',
            'ayah' => 'Âyet no',
            'legacy_source' => 'Eski kaynak',
        ]) : $action, parent::getHeaderActions());

        return [PreviewAction::make()->previewType(ContentType::Ayet), ...$actions];
    }
}
