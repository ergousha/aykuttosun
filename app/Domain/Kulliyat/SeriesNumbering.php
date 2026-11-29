<?php

declare(strict_types=1);

namespace App\Domain\Kulliyat;

/**
 * Seri sıra numarası kuralı (İG §4.5 "İrfan Risaleleri – 1"): numara 1'den başlayan pozitif tam sayıdır ve seri
 * içinde benzersizdir (çöp kutusundaki eserlerin numaraları da dolu sayılır; geri yüklenince çakışmasın). Yeni
 * eser için önerilen numara serideki en büyük numaranın bir fazlasıdır (aradaki boşluklar doldurulmaz: silinen
 * "3. risale"nin numarası başka esere geçmez).
 */
final class SeriesNumbering
{
    public const int FIRST = 1;

    /** books.series_number kolonu (unsigned smallint) sınırı. */
    public const int MAX = 65535;

    /**
     * @param  iterable<int|string|null>  $taken  serideki dolu numaralar
     */
    public static function next(iterable $taken): int
    {
        $max = 0;

        foreach ($taken as $number) {
            if (is_numeric($number)) {
                $max = max($max, (int) $number);
            }
        }

        return min(self::MAX, $max + 1);
    }

    /**
     * @param  iterable<int|string|null>  $taken
     */
    public static function isAvailable(int $number, iterable $taken): bool
    {
        if (! self::isValid($number)) {
            return false;
        }

        foreach ($taken as $existing) {
            if (is_numeric($existing) && (int) $existing === $number) {
                return false;
            }
        }

        return true;
    }

    public static function isValid(int $number): bool
    {
        return $number >= self::FIRST && $number <= self::MAX;
    }

    /**
     * "İrfan Risaleleri – 1" (yol, panel, kart alt yazısı).
     */
    public static function label(string $seriesTitle, int $number): string
    {
        return trim($seriesTitle).' – '.$number;
    }

    /**
     * "İrfan Risaleleri 1" (eski okuyucudaki üst etiket, kapak alternatif metni ve sayfa başlığı).
     */
    public static function shortLabel(string $seriesTitle, int $number): string
    {
        return trim($seriesTitle).' '.$number;
    }
}
