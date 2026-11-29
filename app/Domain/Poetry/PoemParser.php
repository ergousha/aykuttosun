<?php

declare(strict_types=1);

namespace App\Domain\Poetry;

/**
 * Şiir metni ayrıştırıcısı (TG-APP-10, İG §4.3): düz metinde satır sonu mısra, boş satır kıta ayırıcıdır.
 *
 * - Satır sonları (CRLF, CR, Unicode satır/paragraf ayırıcısı) "\n"e çevrilir.
 * - Her mısranın başındaki ve sonundaki yatay boşluk (boşluk, sekme, bölünmez boşluk, sıfır genişlikli boşluk)
 *   kırpılır. Eski site girintiyi kullanmıyordu ve `white-space: pre-line` ile zaten göstermiyordu (K-C3-02).
 * - Yalnızca boşluktan oluşan satır boş satırdır; art arda birden çok boş satır tek bir kıta ayırıcısıdır.
 *   Baştaki ve sondaki boş satırlar atılır.
 * - Mısralar hiçbir zaman birleştirilmez, bölünmez veya yeniden akıtılmaz; satır içindeki boşluklara dokunulmaz.
 */
final class PoemParser
{
    private const string EDGE_SPACE = '/^[\h\x{200B}\x{FEFF}]+|[\h\x{200B}\x{FEFF}]+$/u';

    public static function parse(?string $text): PoemText
    {
        $stanzas = [];
        $current = [];

        foreach (explode("\n", self::unifyLineBreaks($text ?? '')) as $line) {
            $line = self::trimLine($line);

            if ($line === '') {
                if ($current !== []) {
                    $stanzas[] = $current;
                    $current = [];
                }

                continue;
            }

            $current[] = $line;
        }

        if ($current !== []) {
            $stanzas[] = $current;
        }

        return new PoemText($stanzas);
    }

    /**
     * Kaydedilecek biçim: parse()->toText(). Aynı metne ikinci kez uygulanınca değişmez.
     */
    public static function normalize(?string $text): string
    {
        return self::parse($text)->toText();
    }

    private static function unifyLineBreaks(string $text): string
    {
        return str_replace(["\r\n", "\r", "\u{2028}", "\u{2029}"], "\n", $text);
    }

    private static function trimLine(string $line): string
    {
        // Geçersiz UTF-8'de PCRE null döner; metin kaybolmasın diye yalnızca ASCII boşluk kırpılır.
        return preg_replace(self::EDGE_SPACE, '', $line) ?? trim($line, " \t");
    }
}
