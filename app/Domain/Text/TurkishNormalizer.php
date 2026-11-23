<?php

declare(strict_types=1);

namespace App\Domain\Text;

use Normalizer;

/**
 * Türkçe metin normalleştirici (TG-DB-06). search_text kolonuna yazılan metne ve arama sorgusuna
 * AYNI fonksiyon uygulanır.
 *
 *  - Türkçe küçük harf: İ→i, I→ı (mb_strtolower bunu yapmaz)
 *  - Şapkalı harfler sadeleşir: â→a, î→i, û→u
 *  - Boşluklar tek boşluğa iner, baş/son boşluk atılır
 */
final class TurkishNormalizer
{
    private const array UPPER_MAP = ['İ' => 'i', 'I' => 'ı'];

    private const array CIRCUMFLEX_MAP = ['â' => 'a', 'î' => 'i', 'û' => 'u'];

    /** Birleşik nokta (i̇): ayrıştırılmış "İ" küçültüldüğünde oluşur. */
    private const string COMBINING_DOT_ABOVE = "\u{0307}";

    public static function lower(string $text): string
    {
        $text = Normalizer::normalize($text, Normalizer::FORM_C);
        $text = is_string($text) ? $text : '';

        return str_replace(self::COMBINING_DOT_ABOVE, '', mb_strtolower(strtr($text, self::UPPER_MAP), 'UTF-8'));
    }

    public static function normalize(string $text): string
    {
        $text = strtr(self::lower($text), self::CIRCUMFLEX_MAP);

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * Arama için: normalize() + harf/rakam dışındaki karakterler boşluğa döner. search_text kolonu ve
     * arama sorgusu bununla üretilir (aynı fonksiyon, TG-DB-06).
     */
    public static function searchable(string $text): string
    {
        $text = (string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', self::normalize($text));

        return trim($text);
    }

    /**
     * @return list<string> searchable() metninin kelimeleri
     */
    public static function tokens(string $text): array
    {
        $normalized = self::searchable($text);

        return $normalized === '' ? [] : explode(' ', $normalized);
    }
}
