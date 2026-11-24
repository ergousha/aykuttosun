<?php

declare(strict_types=1);

namespace App\Domain\Sayings;

use App\Domain\Text\TurkishNormalizer;

/**
 * Söz metninin karşılaştırma biçimi (TG-APP-11, TG §9.3 "metin normalleştirici"): TurkishNormalizer'ın arama
 * biçimi — Türkçe küçük harf (İ→i, I→ı), şapkalı harfler sadeleşir (â→a, î→i, û→u), harf ve rakam dışındaki
 * her şey (noktalama, tırnaklar, kesme işaretleri ’ ' …) boşluğa döner, boşluklar tekleşir.
 *
 *   "İrfân, gönül işidir!"  ve  "irfan gönül işidir"  → aynı biçim
 */
final class SayingText
{
    public static function normalize(string $text): string
    {
        return TurkishNormalizer::searchable($text);
    }

    /**
     * Tam eşleşme için sabit uzunluklu parmak izi (sayings.fingerprint, indeksli).
     */
    public static function fingerprint(string $text): string
    {
        return hash('sha256', self::normalize($text));
    }

    /**
     * Panelde/aktarımda metnin kendisi: baştaki/sondaki boşluklar ve satır içi fazla boşluklar temizlenir;
     * satır sonları korunur.
     */
    public static function clean(string $text): string
    {
        $lines = preg_split('/\R/u', trim($text)) ?: [];
        $lines = array_map(static fn (string $line): string => trim((string) preg_replace('/[ \t\x{00A0}]+/u', ' ', $line)), $lines);

        return trim(implode("\n", $lines));
    }
}
