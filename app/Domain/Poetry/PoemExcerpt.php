<?php

declare(strict_types=1);

namespace App\Domain\Poetry;

use App\Domain\Text\ExcerptGenerator;

/**
 * Şiirin kısa metinleri, eski tools/build.js ve assets/app.js ile aynı kurallarla:
 *
 * - listExcerpt(): liste satırındaki özet — excerpt(body, 90)
 * - description(): sayfa açıklaması — ilk üç mısra " / " ile, clip(…, 158)
 * - structuredText(): JSON-LD CreativeWork.text — body.slice(0, 500)
 *
 * Eski excerpt() kesilen yerdeki noktalamayı korur ("…, saltanatını,…"); ExcerptGenerator ise kırpar. Eski
 * sayfalarla aynı metin için burada eski algoritma uygulanır (K-C3-03).
 */
final class PoemExcerpt
{
    public const int LIST_LENGTH = 90;

    public const int DESCRIPTION_LENGTH = 158;

    public const int STRUCTURED_TEXT_LENGTH = 500;

    public static function listExcerpt(PoemText $text): string
    {
        return self::excerpt($text->toText(), self::LIST_LENGTH);
    }

    public static function description(PoemText $text): string
    {
        return self::excerpt(implode(' / ', array_slice($text->lines(), 0, 3)), self::DESCRIPTION_LENGTH);
    }

    public static function structuredText(PoemText $text): string
    {
        return mb_substr($text->toText(), 0, self::STRUCTURED_TEXT_LENGTH);
    }

    /**
     * Eski excerpt(t, n): işaretler atılır, boşluklar sadeleşir; n karakterden uzunsa n'de kesilir, yarım kalan
     * son kelime atılır ve "…" eklenir.
     */
    public static function excerpt(string $text, int $length): string
    {
        $text = trim((string) preg_replace('/\s+/u', ' ', ExcerptGenerator::plainText($text)));

        if (mb_strlen($text) <= $length) {
            return $text;
        }

        return preg_replace('/\s\S*$/u', '', mb_substr($text, 0, $length)).'…';
    }
}
