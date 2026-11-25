<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Verse;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;

/**
 * Eski sitenin günün âyeti (data.js ayet; K-C1-08): meal → text, kaynak → sûre/âyet alanları + ham legacy_source.
 * Anahtar metnin özetidir; aynı metinli kayıt (çöp kutusu dahil, birebir) sahiplenilir (LegacyWisdomImport ile aynı).
 *
 * @extends RecordImporter<Verse>
 */
final class VerseImporter extends RecordImporter
{
    public static function key(string $text): string
    {
        return 'ayet:'.substr(hash('sha256', $text), 0, 32);
    }

    public function type(): LegacyType
    {
        return LegacyType::Verse;
    }

    protected function modelClass(): string
    {
        return Verse::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $verse = $dataset->verse();

        if ($verse === null) {
            return [];
        }

        $key = self::key($verse['metin']);

        return [$key => new ImportItem(
            key: $key,
            label: 'Günün âyeti ('.$verse['kaynak'].')',
            content: ['text' => $verse['metin'], ...Verse::sourceAttributes($verse['kaynak'])],
            createOnly: ['status' => ContentStatus::Published, 'published_at' => $context->options->now()],
        )];
    }

    protected function existing(ImportItem $item): ?Model
    {
        $text = $item->content['text'];

        return Verse::query()->withTrashed()->where('text', $text)->get()->first(static fn (Verse $verse): bool => $verse->text === $text);
    }
}
