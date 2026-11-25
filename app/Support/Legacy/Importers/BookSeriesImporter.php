<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Kulliyat\LegacyRisaleler;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Domain\Publishing\ContentStatus;
use App\Models\BookSeries;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\LegacyPublication;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;

/**
 * Külliyat serileri (K-C5-08): "İrfan Risaleleri" (eski şablonlarda sabit ad; data.js risaleler'in serisi) ve
 * /kitaplar'daki "İlmî ve Tasavvufî Eserler — Yakında…" kartı (eseri olmayan yayında seri).
 *
 * @extends RecordImporter<BookSeries>
 */
final class BookSeriesImporter extends RecordImporter
{
    public const string IRFAN = 'irfan-risaleleri';

    public const string COMING_SOON = 'ilmi-ve-tasavvufi-eserler';

    public const array SERIES = [
        self::IRFAN => LegacyRisaleler::SERIES_TITLE,
        self::COMING_SOON => 'İlmî ve Tasavvufî Eserler',
    ];

    public function type(): LegacyType
    {
        return LegacyType::BookSeries;
    }

    protected function modelClass(): string
    {
        return BookSeries::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $items = [];
        $position = 0;

        foreach (self::SERIES as $slug => $title) {
            if ($slug === self::IRFAN && $dataset->items('risaleler') === []) {
                continue;
            }

            $items[$slug] = new ImportItem(
                key: $slug,
                label: $title,
                content: ['title' => $title],
                createOnly: [
                    'slug' => $slug,
                    'sort_order' => ++$position,
                    'status' => ContentStatus::Published,
                    'published_at' => LegacyPublication::at(LegacyPublication::DEFAULT_AT),
                ],
            );
        }

        return $items;
    }

    protected function existing(ImportItem $item): ?Model
    {
        return BookSeries::query()->withTrashed()->where('slug', $item->key)->first();
    }
}
