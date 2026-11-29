<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Sayings\SayingText;
use App\Models\Saying;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;

/**
 * Eski sitenin sözleri (data.js sozler[], sırasıyla; K-C4-07) ve günün sözü (gununSozu; havuzda yoksa sona eklenir).
 * Metin SayingText::clean ile kaydedilir (modelin kendi temizliği); anahtar temizlenmiş metnin özetidir. Kaynakta
 * birebir tekrar eden söz bir kez aktarılır ve raporda uyarı olarak görünür.
 *
 * @extends RecordImporter<Saying>
 */
final class SayingImporter extends RecordImporter
{
    public static function key(string $text): string
    {
        return 'soz:'.substr(hash('sha256', SayingText::clean($text)), 0, 32);
    }

    public function type(): LegacyType
    {
        return LegacyType::Saying;
    }

    protected function modelClass(): string
    {
        return Saying::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $texts = $dataset->sayings();
        $daily = $dataset->dailySaying();

        if ($daily !== null) {
            $texts[] = $daily;
        }

        $items = [];

        foreach ($texts as $index => $text) {
            $key = self::key($text);
            $clean = SayingText::clean($text);

            if (isset($items[$key])) {
                if ($index < count($dataset->sayings())) {
                    $context->result($this->type())->warn('Kaynakta tekrar eden söz bir kez aktarıldı: "'.mb_substr($clean, 0, 60).'"');
                }

                continue;
            }

            $items[$key] = new ImportItem(
                key: $key,
                label: 'Söz "'.mb_substr($clean, 0, 40).(mb_strlen($clean) > 40 ? '…' : '').'"',
                content: ['text' => $clean],
                createOnly: ['sort_order' => $index + 1, 'status' => ContentStatus::Published, 'published_at' => $context->options->now()],
            );
        }

        return $items;
    }

    protected function existing(ImportItem $item): ?Model
    {
        $text = $item->content['text'];

        return Saying::query()->withTrashed()->where('fingerprint', SayingText::fingerprint($text))->get()
            ->first(static fn (Saying $saying): bool => $saying->text === $text);
    }
}
