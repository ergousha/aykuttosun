<?php

declare(strict_types=1);

namespace App\Filament\Resources\TalkSeries\Pages;

use App\Domain\Content\ContentType;
use App\Filament\Actions\PreviewAction;
use App\Filament\Content\Pages\EditContentRecord;
use App\Filament\Content\RevisionHistoryAction;
use App\Filament\Resources\TalkSeries\TalkSeriesResource;
use Filament\Actions\Action;

class EditTalkSeries extends EditContentRecord
{
    /** Sürüm geçmişinde alan adları. */
    public const array FIELD_LABELS = [
        'summary' => 'Kısa tanıtım',
        'description' => 'Detaylı açıklama',
        'youtube_playlist_id' => 'YouTube oynatma listesi',
        'youtube_channel_url' => 'YouTube kanalı',
        'spotify_url' => 'Spotify',
        'apple_podcasts_url' => 'Apple Podcasts',
    ];

    #[\Override]
    protected static string $resource = TalkSeriesResource::class;

    protected function getHeaderActions(): array
    {
        $actions = array_map(
            static fn (Action $action): Action => $action instanceof RevisionHistoryAction ? $action->fieldLabels(self::FIELD_LABELS) : $action,
            parent::getHeaderActions(),
        );

        return [PreviewAction::make()->previewType(ContentType::Sohbet), ...$actions];
    }

    protected function getSaveFormAction(): Action
    {
        return parent::getSaveFormAction()->extraAttributes(['data-test' => 'sohbet-kaydet']);
    }
}
