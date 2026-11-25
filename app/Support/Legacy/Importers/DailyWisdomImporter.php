<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;
use App\Models\DailyWisdomEntry;
use App\Models\LegacyImport;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\ImportItem;
use App\Support\Legacy\RecordImporter;
use Illuminate\Database\Eloquent\Model;

/**
 * Eski sitenin "bugün"ü: aktarım gününün (İstanbul) takvim satırına eski sitenin günün âyeti, hadisi ve sözü yazılır
 * (K-C1-08); geçiş günü ana sayfa eskisinin gösterdiğini gösterir. Anahtar üçlünün özetidir: veri ertesi gün yeniden
 * eşitlenip aktarılırsa o günün satırı eklenir. O gün editör zaten bir plan yaptıysa dokunulmaz (uyarı).
 *
 * @extends RecordImporter<DailyWisdomEntry>
 */
final class DailyWisdomImporter extends RecordImporter
{
    public function type(): LegacyType
    {
        return LegacyType::DailyWisdom;
    }

    protected function modelClass(): string
    {
        return DailyWisdomEntry::class;
    }

    protected function items(LegacyDataset $dataset, ImportContext $context): array
    {
        $verse = $dataset->verse();
        $hadith = $dataset->hadith();
        $saying = $dataset->dailySaying();

        if ($verse === null && $hadith === null && $saying === null) {
            return [];
        }

        $ledger = $context->ledger;
        $key = 'gun:'.substr(hash('sha256', ($verse['metin'] ?? '')."\0".($hadith['metin'] ?? '')."\0".($saying ?? '')), 0, 32);
        $date = $context->options->now()->setTimezone((string) config('app.display_timezone', 'Europe/Istanbul'))->toDateString();
        $existing = $ledger->entry($this->type(), $key);

        return [$key => new ImportItem(
            key: $key,
            label: 'Günlük hikmet takvimi ('.($existing instanceof LegacyImport ? 'aktarılan gün' : $date).')',
            content: [
                'verse_id' => $verse !== null ? $ledger->targetId(LegacyType::Verse, VerseImporter::key($verse['metin'])) : null,
                'hadith_id' => $hadith !== null ? $ledger->targetId(LegacyType::Hadith, HadithImporter::key($hadith['metin'])) : null,
                'saying_id' => $saying !== null ? $ledger->targetId(LegacyType::Saying, SayingImporter::key($saying)) : null,
            ],
            createOnly: ['date' => $date],
        )];
    }

    protected function existing(ImportItem $item): ?Model
    {
        $date = $item->createOnly['date'] ?? null;

        return is_string($date) ? DailyWisdomEntry::query()->whereDate('date', $date)->first() : null;
    }
}
