<?php

declare(strict_types=1);

namespace App\Domain\Text;

use Illuminate\Support\Str;

/**
 * Türkçe harf dönüşümlü kısa adres (slug) üretici (TG-APP-08).
 *
 * ç→c ğ→g ı→i İ→i ö→o ş→s ü→u â→a î→i û→u; diğer harfler ASCII karşılığına çevrilir, harf/rakam dışı
 * her şey tek tireye iner. Benzersizleştirme unique() ile: "baslik", "baslik-2", "baslik-3" …
 */
final class TurkishSlugger
{
    public const int MAX_LENGTH = 180;

    private const array MAP = [
        'ç' => 'c', 'ğ' => 'g', 'ı' => 'i', 'ö' => 'o', 'ş' => 's', 'ü' => 'u',
        'â' => 'a', 'î' => 'i', 'û' => 'u',
    ];

    public static function slugify(string $text, string $fallback = 'icerik'): string
    {
        $text = strtr(TurkishNormalizer::lower($text), self::MAP);
        $text = Str::ascii($text, 'tr');
        $text = (string) preg_replace('/[^a-z0-9]+/', '-', strtolower($text));
        $text = trim($text, '-');

        if (strlen($text) > self::MAX_LENGTH) {
            $cut = substr($text, 0, self::MAX_LENGTH + 1);
            $boundary = strrpos($cut, '-');
            $text = rtrim(substr($cut, 0, $boundary !== false && $boundary > 0 ? $boundary : self::MAX_LENGTH), '-');
        }

        return $text === '' ? $fallback : $text;
    }

    /**
     * @param  callable(string): bool  $exists  verilen slug kullanımda mı?
     */
    public static function unique(string $slug, callable $exists): string
    {
        if (! $exists($slug)) {
            return $slug;
        }

        for ($suffix = 2; ; $suffix++) {
            $candidate = $slug.'-'.$suffix;

            if (! $exists($candidate)) {
                return $candidate;
            }
        }
    }
}
