<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Dosya içinde gömülü PHP, HTML veya SVG kodu arar (çok dilli / polyglot dosyalar, TG-SEC-11).
 *
 * - Baş bölüm (ilk 4 KB): tarayıcıların içerik koklama yaptığı alan; HTML ve SVG belge işaretleri de aranır
 *   ("<?xml" aranmaz: görsel ve PDF'lerin XMP üst verisinde meşru olarak bulunabilir).
 * - Dosyanın tamamı: PHP açılış etiketi ve HTML betik/belge etiketleri. İşaretler bir boşluk veya ">" ile
 *   biter; böylece sıkıştırılmış ikili veride rastlantısal eşleşme olasılığı ihmal edilebilir kalır
 *   (kısa "<?=" etiketi bu yüzden aranmaz; medya dizininde PHP zaten çalışmaz, TG-ENV-08).
 */
final class PolyglotScanner
{
    private const int CHUNK = 1024 * 1024;

    private const int OVERLAP = 32;

    private const int HEAD = 4096;

    private const string BODY_PATTERN = '/<\?php[\s]|<script[\s>]|<html[\s>]|<iframe[\s>]|<body[\s>]|<!doctype\s+html|<object[\s>]|<embed[\s>]/i';

    private const string HEAD_PATTERN = '/<svg[\s>]|<!doctype|<head[\s>]|<a\s+href/i';

    /**
     * @param  resource|string  $file  dosya yolu veya okunabilir akış
     */
    public static function containsCode(mixed $file): bool
    {
        $handle = is_string($file) ? (is_file($file) && is_readable($file) ? fopen($file, 'rb') : false) : $file;

        if (! is_resource($handle)) {
            return true;
        }

        try {
            rewind($handle);
            $tail = '';
            $first = true;

            while (! feof($handle)) {
                $chunk = fread($handle, self::CHUNK);

                if ($chunk === false) {
                    return true;
                }

                if ($first && preg_match(self::HEAD_PATTERN, substr($chunk, 0, self::HEAD)) === 1) {
                    return true;
                }

                $first = false;

                if (preg_match(self::BODY_PATTERN, $tail.$chunk) === 1) {
                    return true;
                }

                $tail = substr($chunk, -self::OVERLAP);
            }

            return false;
        } finally {
            if (is_string($file)) {
                fclose($handle);
            }
        }
    }
}
