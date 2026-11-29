<?php

declare(strict_types=1);

namespace App\Support\DailyWisdom;

use App\Domain\DailyWisdom\WisdomDate;
use App\Domain\DailyWisdom\WisdomKind;
use App\Models\DailyWisdomEntry;
use Illuminate\Support\Facades\DB;

/**
 * Takvime yazma (C1/C4): "Günün Sözü Olarak Ata" (Sözler ekranı), âyet/hadis "takvime ata" ve haftalık/aylık
 * toplu planlama (Günün Sözü takvimi). Bir günün satırı yoksa oluşturulur; varsa yalnızca ilgili sütun değişir.
 */
final class WisdomCalendar
{
    public function assign(WisdomKind $kind, int $id, string $date): DailyWisdomEntry
    {
        $entry = DailyWisdomEntry::query()->whereDate('date', $date)->first() ?? new DailyWisdomEntry(['date' => $date]);
        $entry->setAttribute(DailyWisdomEntry::foreignKeyFor($kind), $id);
        $entry->save();

        return $entry;
    }

    /**
     * Kayıtları başlangıç gününden itibaren seçim sırasıyla ardışık günlere dağıtır; kayıtlar veya $days gün
     * bitince durur. $overwrite false ise o tür için zaten ataması olan günler atlanır (kayıt sonraki boş güne
     * kalır).
     *
     * @param  list<int>  $ids
     * @return int yazılan gün sayısı
     */
    public function plan(WisdomKind $kind, array $ids, string $startDate, int $days, bool $overwrite = false): int
    {
        $ids = array_values(array_filter($ids, static fn (int $id): bool => $id > 0));

        if ($ids === [] || $days < 1) {
            return 0;
        }

        $column = DailyWisdomEntry::foreignKeyFor($kind);

        return DB::transaction(function () use ($kind, $ids, $startDate, $days, $overwrite, $column): int {
            $written = 0;

            for ($offset = 0; $offset < $days && $written < count($ids); $offset++) {
                $date = WisdomDate::addDays($startDate, $offset);
                $entry = DailyWisdomEntry::query()->whereDate('date', $date)->first();

                if (! $overwrite && $entry?->getAttribute($column) !== null) {
                    continue;
                }

                $this->assign($kind, $ids[$written], $date);
                $written++;
            }

            return $written;
        });
    }
}
