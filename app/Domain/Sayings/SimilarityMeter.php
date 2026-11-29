<?php

declare(strict_types=1);

namespace App\Domain\Sayings;

/**
 * İki sözün benzerlik oranı (TG-APP-11, TG §9.3 "benzerlik ölçer"): normalleştirilmiş metinlerin (SayingText)
 * KARAKTER düzeyinde Levenshtein uzaklığından:  oran = 1 − uzaklık / max(uzunluk).
 *
 * Çok baytlı güvenlidir: PHP'nin similar_text()/levenshtein() işlevleri baytla çalışır ve "ğ", "ş" gibi iki
 * baytlı harfleri iki karakter sayar; burada metin önce Unicode karakterlere (mb_str_split) bölünür.
 * Eşik denetiminde (isSimilar) uzunluk farkı ve karakter torbası ile erken eleme, ardından yalnızca eşiğin izin
 * verdiği en büyük uzaklık bandında (Ukkonen) dinamik programlama yapılır; havuz büyüse de hızlı kalır.
 */
final class SimilarityMeter
{
    /**
     * Normalleştirilmiş iki metnin benzerlik oranı, 0.0–1.0. İkisi de boşsa 1.0.
     */
    public static function ratio(string $a, string $b): float
    {
        $left = self::chars($a);
        $right = self::chars($b);
        $longest = max(count($left), count($right));

        if ($longest === 0) {
            return 1.0;
        }

        return 1 - self::distance($left, $right, $longest) / $longest;
    }

    /**
     * Oran eşiğe (0.0–1.0, ör. 0.9) eşit veya büyükse true.
     */
    public static function isSimilar(string $a, string $b, float $threshold): bool
    {
        $left = self::chars($a);
        $right = self::chars($b);
        $longest = max(count($left), count($right));

        if ($longest === 0) {
            return true;
        }

        // Kayan nokta hatası olmasın diye küçük bir pay: 0.9 × 10 = 9.000000000000002 gibi.
        $maxDistance = (int) floor((1 - $threshold) * $longest + 1e-9);

        if (abs(count($left) - count($right)) > $maxDistance || self::bagDistance($left, $right) > $maxDistance) {
            return false;
        }

        return self::distance($left, $right, $maxDistance) <= $maxDistance;
    }

    /**
     * @return list<string>
     */
    private static function chars(string $text): array
    {
        return $text === '' ? [] : mb_str_split($text, 1, 'UTF-8');
    }

    /**
     * Karakter torbası uzaklığı: Levenshtein uzaklığının alt sınırı (her düzenleme torbayı en çok bir
     * karakter değiştirir).
     *
     * @param  list<string>  $left
     * @param  list<string>  $right
     */
    private static function bagDistance(array $left, array $right): int
    {
        $counts = [];

        foreach ($left as $char) {
            $counts[$char] = ($counts[$char] ?? 0) + 1;
        }

        foreach ($right as $char) {
            $counts[$char] = ($counts[$char] ?? 0) - 1;
        }

        $surplus = 0;
        $deficit = 0;

        foreach ($counts as $count) {
            if ($count > 0) {
                $surplus += $count;
            } else {
                $deficit -= $count;
            }
        }

        return max($surplus, $deficit);
    }

    /**
     * Bantlı Levenshtein uzaklığı; uzaklık $limit'i aşarsa $limit + 1 döner.
     *
     * @param  list<string>  $left
     * @param  list<string>  $right
     */
    private static function distance(array $left, array $right, int $limit): int
    {
        $n = count($left);
        $m = count($right);

        if ($n === 0 || $m === 0) {
            return min(max($n, $m), $limit + 1);
        }

        $infinity = $limit + 1;
        $previous = [];

        for ($j = 0; $j <= $m; $j++) {
            $previous[$j] = $j <= $limit ? $j : $infinity;
        }

        for ($i = 1; $i <= $n; $i++) {
            $from = max(1, $i - $limit);
            $to = min($m, $i + $limit);
            $current = array_fill(0, $m + 1, $infinity);
            $current[0] = $i <= $limit ? $i : $infinity;
            $rowMinimum = $current[0];

            for ($j = $from; $j <= $to; $j++) {
                $cost = $left[$i - 1] === $right[$j - 1] ? 0 : 1;
                $value = min($previous[$j] + 1, $current[$j - 1] + 1, $previous[$j - 1] + $cost);
                $current[$j] = min($value, $infinity);
                $rowMinimum = min($rowMinimum, $current[$j]);
            }

            if ($rowMinimum > $limit) {
                return $infinity;
            }

            $previous = $current;
        }

        return min($previous[$m], $infinity);
    }
}
