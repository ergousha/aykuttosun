<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

/**
 * Günün âyeti ve günün hadîs-i şerîfi kartlarının paylaşım metnini üretir (İG §4.1).
 *
 * Âyette Arapça metin varsa üstte ayrı paragraf olarak yer alır; ardından meal ve varsa yeni satırda
 * "— {kaynak}" gelir. Hadiste giriş cümlesi varsa üstte yer alır; ardından hadis metni ve varsa yeni
 * satırda "— {kaynak}" eklenir.
 */
final class WisdomShareText
{
    public static function verse(string $text, string $sourceLabel = '', ?string $arabicText = null): string
    {
        $arabic = trim((string) $arabicText);
        $meal = trim($text);
        $source = trim($sourceLabel);

        $body = $arabic !== '' && $meal !== ''
            ? $arabic."\n\n".$meal
            : ($arabic !== '' ? $arabic : $meal);

        return self::appendSource($body, $source);
    }

    public static function hadith(string $text, ?string $source = null, ?string $intro = null): string
    {
        $opening = trim((string) $intro);
        $bodyText = trim($text);
        $reference = trim((string) $source);

        $body = $opening !== '' && $bodyText !== ''
            ? $opening."\n".$bodyText
            : ($opening !== '' ? $opening : $bodyText);

        return self::appendSource($body, $reference);
    }

    private static function appendSource(string $body, string $source): string
    {
        if ($source === '') {
            return $body;
        }

        return $body === '' ? $source : $body."\n— ".$source;
    }
}
