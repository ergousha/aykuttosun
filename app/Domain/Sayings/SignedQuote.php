<?php

declare(strict_types=1);

namespace App\Domain\Sayings;

/**
 * İmzalı kopya metni (İG §7, TG §9.3 "imzalı kopya metni"): “…” — Aykut Tosun. Ziyaretçi tarafındaki
 * karşılığı resources/js/site/share.js signed() ile aynı biçimdir (data-copy-text + data-copy-signed,
 * data-share-quote). unquote() içe aktarmada satırı saran tırnakları atar.
 */
final class SignedQuote
{
    public const string SIGNATURE = 'Aykut Tosun';

    public static function make(string $text, string $signature = self::SIGNATURE): string
    {
        return '“'.trim($text).'” — '.$signature;
    }

    /**
     * Metni bütünüyle saran tek bir tırnak çiftini ("…", “…”) kaldırır; içteki tırnaklara dokunmaz.
     */
    public static function unquote(string $text): string
    {
        $text = trim($text);

        foreach ([['"', '"'], ['“', '”'], ['«', '»']] as [$open, $close]) {
            if (mb_strlen($text) >= 2 && str_starts_with($text, $open) && str_ends_with($text, $close)) {
                $inner = mb_substr($text, mb_strlen($open), mb_strlen($text) - mb_strlen($open) - mb_strlen($close));

                if (! str_contains($inner, $open) && ! str_contains($inner, $close)) {
                    return trim($inner);
                }
            }
        }

        return $text;
    }
}
