<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * Telefon numarası maskeleme (TG-SEC-13: "Günlüklere telefon numarası maskelenerek yazılır").
 *
 * mask():     tek numara → ilk iki ve son iki rakam görünür, arası yıldız; başta "+" varsa korunur.
 *             "+905550000001" → "+90********01", "05550000001" → "05*******01".
 * maskText(): serbest metindeki (günlük satırı, istisna iletisi, SQL bağları, JSON) numaraları bulup maskeler:
 *             E.164 ("+90 555 000 00 01" ayraçlı yazım dahil), "+" olmadan uluslararası TR cep numarası
 *             (WhatsApp wa_id "905550000001", "0090…") ve ülke içi TR cep numarası ("0555 000 00 01", "5550000001").
 *             Maskeli çıktı yeniden maskelenmez (yıldızlar rakam dizisini böler).
 *
 * Uygulama: App\Support\Logging\MaskPhoneNumbers günlük kanallarının biçimleyicisini sarar (config/logging.php tap).
 */
final class PhoneMasker
{
    private const int VISIBLE_HEAD = 2;

    private const int VISIBLE_TAIL = 2;

    /** Aranan biçimler, sırayla (önce en belirgin olan E.164). */
    private const array PATTERNS = [
        // E.164, rakamlar arasında boşluk/nokta/kısa çizgi olabilir.
        '/(?<![\w+*])\+[1-9](?:[ .\-]?\d){6,14}(?![\d*])/',
        // "+" olmadan uluslararası TR cep (90 5xx …) ve 00 önekli yazım.
        '/(?<![\w+*])(?:00)?90[ .\-]?5\d{2}(?:[ .\-]?\d){7}(?![\d*])/',
        // Ülke içi TR cep: 05xx … veya 5xx …
        '/(?<![\w+*])0?5\d{2}(?:[ .\-]?\d){7}(?![\d*])/',
    ];

    public static function mask(string $number): string
    {
        $trimmed = trim($number);
        $digits = (string) preg_replace('/\D+/', '', $trimmed);
        $plus = str_starts_with($trimmed, '+') ? '+' : '';
        $length = strlen($digits);

        if ($length <= self::VISIBLE_HEAD + self::VISIBLE_TAIL) {
            return $plus.str_repeat('*', $length);
        }

        return $plus
            .substr($digits, 0, self::VISIBLE_HEAD)
            .str_repeat('*', $length - self::VISIBLE_HEAD - self::VISIBLE_TAIL)
            .substr($digits, -self::VISIBLE_TAIL);
    }

    public static function maskText(string $text): string
    {
        if (preg_match('/\d{6}/', (string) preg_replace('/[ .\-]/', '', $text)) !== 1) {
            return $text;
        }

        foreach (self::PATTERNS as $pattern) {
            $text = (string) preg_replace_callback($pattern, static fn (array $match): string => self::mask($match[0]), $text);
        }

        return $text;
    }
}
