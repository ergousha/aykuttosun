<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Blocks\LegacyTextConverter;
use App\Domain\Legacy\FormatProfile;
use App\Domain\Legacy\FormatProfiles;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyMediaCatalog;
use App\Domain\Media\MediaRole;
use App\Domain\Publishing\ContentStatus;
use App\Models\Writing;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\LegacyPublication;
use App\Support\Legacy\RecordImporter;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;

/**
 * Makale ve deneme (data.js makaleler[] / denemeler[]; K-C2-02): gövde LegacyTextConverter::fromBody ile bloklara,
 * tarih → signed_at, sıra → sort_order, PDF → pdf rolü. Biçim denetimi eski gövdenin "## / ###" başlıkları, Arapça
 * paragrafları ve "[n]" dipnot göndermeleriyle kayıtlı blokları karşılaştırır.
 *
 * @template TWriting of Writing
 *
 * @extends RecordImporter<TWriting>
 */
abstract class WritingImporter extends RecordImporter
{
    abstract protected function dataKey(): string;

    abstract protected function pathPrefix(): string;

    protected function publishedAt(?string $date): CarbonImmutable
    {
        return LegacyPublication::article($date);
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $items = [];

        foreach ($dataset->items($this->dataKey()) as $index => $legacy) {
            $slug = LegacyDataset::text($legacy, 'slug');
            $body = is_string($legacy['body'] ?? null) ? $legacy['body'] : '';
            $date = LegacyDataset::text($legacy, 'tarih');
            $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? $date : null;

            if ($slug === '') {
                $context->result($this->type())->fail($this->dataKey().'['.$index.']: slug yok; aktarılamadı.');

                continue;
            }

            $items[$slug] = new ImportItem(
                key: $slug,
                label: LegacyDataset::text($legacy, 'title').' ('.$this->pathPrefix().$slug.')',
                content: [
                    'title' => LegacyDataset::text($legacy, 'title'),
                    'body' => LegacyTextConverter::fromBody($body),
                    'signed_at' => $date,
                ],
                createOnly: [
                    'slug' => $slug,
                    'sort_order' => $index + 1,
                    'status' => ContentStatus::Published,
                    'published_at' => $this->publishedAt($date),
                ],
                media: LegacyDataset::text($legacy, 'pdf') !== '' ? [MediaRole::Pdf->value => LegacyMediaCatalog::writingPdfKey($this->type(), $slug)] : [],
                profile: FormatProfiles::fromLegacyBody($body),
            );
        }

        return $items;
    }

    protected function existing(ImportItem $item): ?Model
    {
        return $this->modelClass()::query()->withTrashed()->where('slug', $item->key)->first();
    }

    protected function targetProfile(Model $model): ?FormatProfile
    {
        return FormatProfiles::fromBlocks($model->getAttribute('body'));
    }
}
