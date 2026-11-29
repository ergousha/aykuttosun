<?php

declare(strict_types=1);

namespace App\Domain\Text;

/**
 * Tahmini okuma süresi: dakikada 200 kelime, en az 1 dakika (TG-APP-08). Eski sitedeki readMin() ile aynı
 * yuvarlama kullanılır.
 */
final class ReadingTime
{
    public const int WORDS_PER_MINUTE = 200;

    public static function words(string $text): int
    {
        return (int) preg_match_all('/\S+/u', $text);
    }

    public static function minutes(string $text): int
    {
        return max(1, (int) round(self::words($text) / self::WORDS_PER_MINUTE));
    }
}
