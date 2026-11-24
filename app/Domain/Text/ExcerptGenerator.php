<?php

declare(strict_types=1);

namespace App\Domain\Text;

/**
 * Özet boşsa metnin başından özet üretir (TG-APP-08). Eski sitedeki excerpt()/plainText() davranışı:
 * başlık işaretleri (## / ###) ve **kalın** / *italik* işaretleri atılır, boşluklar sadeleşir, metin
 * kelime sınırında kesilip "…" eklenir.
 */
final class ExcerptGenerator
{
    public const int DEFAULT_LENGTH = 160;

    public static function plainText(string $text): string
    {
        $text = (string) preg_replace('/(^|\n)#{2,3} /u', '$1', $text);
        $text = (string) preg_replace('/\*\*([^*]+?)\*\*/u', '$1', $text);

        return (string) preg_replace('/(^|[^*])\*([^*\s][^*]*?)\*(?!\*)/u', '$1$2', $text);
    }

    public static function generate(string $text, int $length = self::DEFAULT_LENGTH): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', self::plainText($text)));

        if (mb_strlen($text) <= $length) {
            return $text;
        }

        $cut = mb_substr($text, 0, $length);
        $trimmed = (string) preg_replace('/\s\S*$/u', '', $cut);

        return rtrim($trimmed === '' ? $cut : $trimmed, " \t,;:.-–—").'…';
    }

    /**
     * Eski sitenin excerpt()'i birebir: kesilen yerdeki noktalama korunur ("…ezberler,…"). Eski sayfalarla aynı
     * çıkması gereken açıklamalarda kullanılır (şiir, risale; K-C3, K-CD-03).
     */
    public static function legacy(string $text, int $length): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', self::plainText($text)));

        if (mb_strlen($text) <= $length) {
            return $text;
        }

        return preg_replace('/\s\S*$/u', '', mb_substr($text, 0, $length)).'…';
    }
}
