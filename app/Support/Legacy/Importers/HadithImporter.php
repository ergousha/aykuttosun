<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Hadith;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;

/**
 * Eski sitenin günün hadisi (data.js hadis; K-C1-08): giris → intro (boşsa null), metin → text (satır sonları
 * korunur), kaynak → source.
 *
 * @extends RecordImporter<Hadith>
 */
final class HadithImporter extends RecordImporter
{
    public static function key(string $text): string
    {
        return 'hadis:'.substr(hash('sha256', $text), 0, 32);
    }

    public function type(): LegacyType
    {
        return LegacyType::Hadith;
    }

    protected function modelClass(): string
    {
        return Hadith::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $hadith = $dataset->hadith();

        if ($hadith === null) {
            return [];
        }

        $key = self::key($hadith['metin']);

        return [$key => new ImportItem(
            key: $key,
            label: 'Günün hadisi ('.$hadith['kaynak'].')',
            content: [
                'intro' => $hadith['giris'] === '' ? null : $hadith['giris'],
                'text' => $hadith['metin'],
                'source' => $hadith['kaynak'],
            ],
            createOnly: ['status' => ContentStatus::Published, 'published_at' => $context->options->now()],
        )];
    }

    protected function existing(ImportItem $item): ?Model
    {
        $text = $item->content['text'];

        return Hadith::query()->withTrashed()->where('text', $text)->get()->first(static fn (Hadith $hadith): bool => $hadith->text === $text);
    }
}
