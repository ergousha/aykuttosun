<?php

declare(strict_types=1);

namespace App\Domain\Talks;

/**
 * Sohbet serisinin "detaylı açıklama paragrafları" (eski data.js text[]). Veritabanında JSON dizi olarak saklanır;
 * panelde tek bir metin alanında, paragraflar boş bir satırla ayrılarak düzenlenir. Paragraf içindeki tek satır
 * sonu korunur. Eski verideki paragraflar (kırpılmış, boş satırsız) iki yönde de kayıpsız dönüşür.
 */
final class Paragraphs
{
    /**
     * Metin alanından paragraf listesi: boş satır(lar) ayırır, paragraflar kırpılır, boşlar atılır.
     *
     * @return list<string>
     */
    public static function fromText(?string $text): array
    {
        $text = str_replace(["\r\n", "\r"], "\n", (string) $text);

        return self::clean(preg_split('/\n[ \t]*\n/u', $text) ?: []);
    }

    /**
     * Paragraf listesinden metin alanı değeri.
     *
     * @param  array<mixed>|null  $paragraphs
     */
    public static function toText(?array $paragraphs): string
    {
        return implode("\n\n", self::clean($paragraphs ?? []));
    }

    /**
     * Dizi ya da metin (panelden veya içe aktarımdan) → temiz paragraf listesi.
     *
     * @return list<string>
     */
    public static function normalize(mixed $value): array
    {
        if (is_string($value)) {
            return self::fromText($value);
        }

        return is_array($value) ? self::clean($value) : [];
    }

    /**
     * @param  array<mixed>  $parts
     * @return list<string>
     */
    private static function clean(array $parts): array
    {
        $paragraphs = [];

        foreach ($parts as $part) {
            if (! is_string($part)) {
                continue;
            }

            $part = trim(str_replace(["\r\n", "\r"], "\n", $part));

            if ($part !== '') {
                $paragraphs[] = $part;
            }
        }

        return $paragraphs;
    }
}
