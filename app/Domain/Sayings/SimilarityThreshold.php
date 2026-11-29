<?php

declare(strict_types=1);

namespace App\Domain\Sayings;

/**
 * Mükerrer söz uyarısının benzerlik eşiği (TG-APP-11): yüzde, ayarlarda saklanır (settings anahtarı KEY).
 */
final class SimilarityThreshold
{
    public const string KEY = 'sozler.benzerlik_esigi';

    public const int DEFAULT = 90;

    public const int MIN = 50;

    public const int MAX = 100;

    /**
     * Ayardaki değeri yüzdeye çevirir; geçersizse varsayılan, aralık dışıysa sınıra çekilir.
     */
    public static function percent(mixed $value): int
    {
        if (! is_numeric($value)) {
            return self::DEFAULT;
        }

        return max(self::MIN, min(self::MAX, (int) round((float) $value)));
    }

    public static function ratio(mixed $value): float
    {
        return self::percent($value) / 100;
    }
}
