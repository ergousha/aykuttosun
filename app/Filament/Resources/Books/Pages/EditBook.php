<?php

declare(strict_types=1);

namespace App\Filament\Resources\Books\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\Books\Actions\AddSectionAction;
use App\Filament\Resources\Books\BookResource;
use Filament\Actions\Action;

class EditBook extends EditContentRecord
{
    #[\Override]
    protected static string $resource = BookResource::class;

    protected function getHeaderActions(): array
    {
        $actions = array_map(
            static fn (Action $action): Action => $action instanceof RevisionHistoryAction ? $action->fieldLabels(BookResource::FIELD_LABELS) : $action,
            parent::getHeaderActions(),
        );

        return [PreviewAction::make()->previewType(ContentType::Eser), AddSectionAction::make(), ...$actions];
    }

    /**
     * Gövde bu sayfada değil bölüm sayfalarında düzenlenir; yüzlerce KB'lık gövde Livewire anlık görüntüsüne
     * konmaz (K-CD-11).
     *
     * @return list<string>
     */
    protected function attributesNotInForm(): array
    {
        return [...parent::attributesNotInForm(), 'body'];
    }
}
