<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Kulliyat\LegacyRisaleler;
use App\Domain\Legacy\FormatProfile;
use App\Domain\Legacy\FormatProfiles;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyMediaCatalog;
use App\Domain\Legacy\LegacyType;
use App\Domain\Media\MediaRole;
use App\Domain\Publishing\ContentStatus;
use App\Models\Book;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\LegacyPublication;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;

/**
 * Dört İrfan Risalesi (data.js risaleler + risaleler.js tam metinleri; K-C5-08, LegacyRisaleler): tam metin bloklara
 * çevrilir, kapak ve tam metin PDF'i bağlanır. Biçim denetimi risaleler.js bloklarından (h/p/q/v, kaynak, "• ")
 * çıkarılan özetle kayıtlı gövdeyi karşılaştırır.
 *
 * @extends RecordImporter<Book>
 */
final class BookImporter extends RecordImporter
{
    public function type(): LegacyType
    {
        return LegacyType::Book;
    }

    protected function modelClass(): string
    {
        return Book::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $seriesId = $context->ledger->targetId(LegacyType::BookSeries, BookSeriesImporter::IRFAN);
        $texts = [];

        foreach ($dataset->risaleTexts() as $slug => $text) {
            if (is_array($text)) {
                $texts[is_string($text['slug'] ?? null) ? $text['slug'] : (string) $slug] = $text;
            }
        }

        $items = [];

        foreach (LegacyRisaleler::parse($dataset->dataJs(), $dataset->risalelerJs()) as $risale) {
            $legacyBlocks = $texts[$risale->slug]['blocks'] ?? [];

            $items[$risale->slug] = new ImportItem(
                key: $risale->slug,
                label: $risale->title.' (/risale/'.$risale->slug.')',
                content: [
                    'series_id' => $seriesId,
                    'series_number' => $risale->number,
                    'title' => $risale->title,
                    'subtitle' => $risale->subtitle === '' ? null : $risale->subtitle,
                    'body' => $risale->blocks,
                ],
                createOnly: [
                    'slug' => $risale->slug,
                    'sort_order' => $risale->number,
                    'status' => ContentStatus::Published,
                    'published_at' => LegacyPublication::book($risale->number),
                ],
                media: array_filter([
                    MediaRole::Cover->value => $risale->coverUrl !== '' ? LegacyMediaCatalog::coverKey($risale->number) : null,
                    MediaRole::Pdf->value => $risale->pdfUrl !== '' ? LegacyMediaCatalog::risalePdfKey($risale->number) : null,
                ]),
                profile: FormatProfiles::fromRisaleBlocks(is_array($legacyBlocks) ? array_values(array_filter($legacyBlocks, is_array(...))) : []),
            );
        }

        return $items;
    }

    protected function existing(ImportItem $item): ?Model
    {
        return Book::query()->withTrashed()->where('slug', $item->key)->first();
    }

    protected function targetProfile(Model $model): ?FormatProfile
    {
        return FormatProfiles::fromBlocks($model->getAttribute('body'), withSections: true);
    }
}
