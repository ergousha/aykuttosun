<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Talks\LegacyTalkSeries;
use App\Models\TalkSeries;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\LegacyPublication;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;

/**
 * Eski sitenin dört sohbet serisi (data.js sohbetler; K-C6-05, LegacyTalkSeries). TalkSeriesSeeder her ortamda aynı
 * serileri kurar; aktarım onları slug ile sahiplenir.
 *
 * @extends RecordImporter<TalkSeries>
 */
final class TalkSeriesImporter extends RecordImporter
{
    public function type(): LegacyType
    {
        return LegacyType::TalkSeries;
    }

    protected function modelClass(): string
    {
        return TalkSeries::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $items = [];

        foreach ($dataset->items('sohbetler') as $position => $legacy) {
            $attributes = LegacyTalkSeries::toAttributes($legacy, $position);
            $slug = $attributes['slug'];
            $sortOrder = $attributes['sort_order'];
            unset($attributes['slug'], $attributes['sort_order']);

            $items[$slug] = new ImportItem(
                key: $slug,
                label: $attributes['title'].' (/sohbet/'.$slug.')',
                content: $attributes,
                createOnly: [
                    'slug' => $slug,
                    'sort_order' => $sortOrder,
                    'status' => ContentStatus::Published,
                    'published_at' => LegacyPublication::at(LegacyPublication::DEFAULT_AT),
                ],
            );
        }

        return $items;
    }

    protected function existing(ImportItem $item): ?Model
    {
        return TalkSeries::query()->withTrashed()->where('slug', $item->key)->first();
    }
}
