<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Saklama adları (TG-SEC-12): rastgele 128 bit ad + biçimden gelen uzantı, iki düzeyli dizin
 * (ab/cd/abcd….jpg). Özgün dosya adı yalnızca veritabanında tutulur.
 */
final class MediaPath
{
    public static function generate(MediaFormat $format): string
    {
        $name = bin2hex(random_bytes(16));

        return sprintf('%s/%s/%s.%s', substr($name, 0, 2), substr($name, 2, 2), $name, $format->extension());
    }

    /**
     * Ana dosyanın yanındaki varyant: ab/cd/<ad>-640.webp
     */
    public static function variant(string $path, int $width, MediaFormat $format): string
    {
        $directory = dirname($path);
        $name = pathinfo($path, PATHINFO_FILENAME);

        return ($directory === '.' ? '' : $directory.'/').sprintf('%s-%d.%s', $name, $width, $format->extension());
    }

    /**
     * Ana dosyanın uzantısını değiştirir (ör. AVIF yükleme WebP olarak yayımlanır).
     */
    public static function withFormat(string $path, MediaFormat $format): string
    {
        $directory = dirname($path);
        $name = pathinfo($path, PATHINFO_FILENAME);

        return ($directory === '.' ? '' : $directory.'/').$name.'.'.$format->extension();
    }
}
