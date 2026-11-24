<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

/**
 * Atama olmayan günlerde günün sözünü yayımlanmış sözler havuzundan deterministik seçer (TG-APP-06, İG §4.1).
 *
 * Algoritma (docs/kararlar.md K-C1-03):
 *   - Tohum, günün numarasıdır (WisdomDate::dayNumber: 1970-01-01'den bu yana gün). Rastgelelik yoktur:
 *     aynı gün ve aynı havuz her istekte, her sunucuda aynı sözü verir.
 *   - Havuz (n söz) n günlük "devir"lere bölünür: k. gün, c = ⌊k / n⌋ devrinin (k mod n). sırasıdır.
 *   - Her devrin sırası, söz kimliklerinin "c:kimlik" xxh64 özetine göre dizilmesiyle bulunur: her devir
 *     farklı, rastgele görünen bir sıra; bir devirde her söz tam bir kez çıkar (n gün boyunca tekrar yok).
 *   - Devir geçişinde (önceki devrin son sözü yeni devrin ilk sözüyle aynıysa) yeni devrin ilk iki sözü yer
 *     değiştirir; n = 2'de sözler dönüşümlü gelir. Böylece havuzda en az iki söz varsa ardışık iki gün asla aynı
 *     söz çıkmaz.
 *   - Yalnızca kimlikler kullanılır: bir sözün metni düzenlenince seçim değişmez. Havuza söz eklenince veya
 *     çıkınca (yayına alma, yayından kaldırma) sıralar yeniden hesaplanır; bugünün sözü de değişebilir.
 */
final class DailySayingPicker
{
    /**
     * @param  iterable<int>  $sayingIds  yayımlanmış sözlerin kimlikleri (sıra önemsiz)
     */
    public static function pick(string $date, iterable $sayingIds): ?int
    {
        $ids = self::normalizeIds($sayingIds);
        $count = count($ids);

        if ($count === 0) {
            return null;
        }

        if ($count === 1) {
            return $ids[0];
        }

        $day = WisdomDate::dayNumber($date);

        if ($count === 2) {
            return $ids[self::floorMod($day, 2)];
        }

        $cycle = self::floorDiv($day, $count);
        $position = $day - $cycle * $count;
        $order = self::cycleOrder($cycle, $ids);

        if ($position <= 1) {
            $previous = self::cycleOrder($cycle - 1, $ids);

            if ($order[0] === $previous[$count - 1]) {
                [$order[0], $order[1]] = [$order[1], $order[0]];
            }
        }

        return $order[$position];
    }

    /**
     * @param  list<int>  $ids  sıralı, tekil kimlikler
     * @return list<int>
     */
    private static function cycleOrder(int $cycle, array $ids): array
    {
        $keyed = [];

        foreach ($ids as $id) {
            $keyed[] = [hash('xxh64', $cycle.':'.$id), $id];
        }

        usort($keyed, static fn (array $a, array $b): int => [$a[0], $a[1]] <=> [$b[0], $b[1]]);

        return array_map(static fn (array $pair): int => $pair[1], $keyed);
    }

    /**
     * @param  iterable<int>  $ids
     * @return list<int>
     */
    private static function normalizeIds(iterable $ids): array
    {
        $unique = [];

        foreach ($ids as $id) {
            if ($id > 0) {
                $unique[$id] = $id;
            }
        }

        $ids = array_values($unique);
        sort($ids);

        return $ids;
    }

    private static function floorDiv(int $value, int $divisor): int
    {
        return (int) floor($value / $divisor);
    }

    private static function floorMod(int $value, int $divisor): int
    {
        return $value - self::floorDiv($value, $divisor) * $divisor;
    }
}
