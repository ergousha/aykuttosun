<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\FormatProfile;
use App\Domain\Legacy\FormatProfiles;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Domain\Poetry\LegacyPoemConverter;
use App\Domain\Publishing\ContentStatus;
use App\Models\Poem;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\LegacyPublication;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;

/**
 * Şiirler (data.js siirler[]; K-C3-01, LegacyPoemConverter): kıtalar → body, son kıta yalnızca imzaysa → signature,
 * sıra → sort_order, yayın tarihi imzadaki tarih (PoemSeeder ile aynı). Biçim denetimi eski gövdenin kıta ve mısra
 * sayısıyla şiir + imzayı karşılaştırır.
 *
 * @extends RecordImporter<Poem>
 */
final class PoemImporter extends RecordImporter
{
    public function type(): LegacyType
    {
        return LegacyType::Poem;
    }

    protected function modelClass(): string
    {
        return Poem::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $legacyBodies = [];

        foreach ($dataset->items('siirler') as $legacy) {
            $legacyBodies[LegacyDataset::text($legacy, 'slug')] = is_string($legacy['body'] ?? null) ? $legacy['body'] : '';
        }

        $items = [];

        foreach (LegacyPoemConverter::fromDataJs($dataset->dataJs()) as $poem) {
            $items[$poem->slug] = new ImportItem(
                key: $poem->slug,
                label: $poem->title.' (/siir/'.$poem->slug.')',
                content: ['title' => $poem->title, 'body' => $poem->body, 'signature' => $poem->signature],
                createOnly: [
                    'slug' => $poem->slug,
                    'sort_order' => $poem->sortOrder,
                    'status' => ContentStatus::Published,
                    'published_at' => LegacyPublication::poem($poem->signatureDate, $poem->sortOrder),
                ],
                profile: FormatProfiles::fromLegacyPoem($legacyBodies[$poem->slug] ?? ''),
            );
        }

        return $items;
    }

    protected function existing(ImportItem $item): ?Model
    {
        return Poem::query()->withTrashed()->where('slug', $item->key)->first();
    }

    protected function targetProfile(Model $model): ?FormatProfile
    {
        $body = $model->getAttribute('body');
        $signature = $model->getAttribute('signature');

        return FormatProfiles::fromPoem(is_string($body) ? $body : '', is_string($signature) ? $signature : null);
    }
}
