<?php

declare(strict_types=1);

namespace App\Support\Backups;

use Closure;
use RuntimeException;

/**
 * TarWriter'ın yazdığı (ve genel ustar/GNU) arşivi okur; kayıtları sırayla, içerikleri parça parça verir.
 */
final class TarReader
{
    /**
     * Her dosya kaydı için $visit(ad, boyut, okuyucu) çağrılır; okuyucu içeriği verilen hedef akışa kopyalar
     * (çağrılmazsa içerik atlanır).
     *
     * @param  Closure(string, int, Closure(resource): void): void  $visit
     */
    public static function each(string $path, Closure $visit): void
    {
        $handle = fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Arşiv açılamadı: '.basename($path));
        }

        try {
            $longName = null;

            while (true) {
                $header = fread($handle, TarWriter::BLOCK);

                if ($header === false || strlen($header) < TarWriter::BLOCK || trim($header, "\0") === '') {
                    return;
                }

                self::verifyChecksum($header);

                $name = rtrim(substr($header, 0, 100), "\0");
                $size = (int) octdec(trim(substr($header, 124, 12), "\0 "));
                $type = $header[156];
                $prefix = rtrim(substr($header, 345, 155), "\0");
                $start = ftell($handle);
                $padded = (int) (ceil($size / TarWriter::BLOCK) * TarWriter::BLOCK);

                if ($type === 'L') {
                    $longName = $size > 0 ? rtrim((string) fread($handle, $size), "\0") : '';
                    fseek($handle, (int) $start + $padded);

                    continue;
                }

                $fullName = $longName ?? ($prefix === '' ? $name : $prefix.'/'.$name);
                $longName = null;

                if ($type === '0' || $type === "\0") {
                    $visit($fullName, $size, static function ($target) use ($handle, $size): void {
                        if (stream_copy_to_stream($handle, $target, $size) !== $size) {
                            throw new RuntimeException('Arşiv eksik: kayıt beklenenden kısa.');
                        }
                    });
                }

                fseek($handle, (int) $start + $padded);
            }
        } finally {
            fclose($handle);
        }
    }

    /**
     * Arşivdeki kayıt adları ve boyutları.
     *
     * @return array<string, int>
     */
    public static function listing(string $path): array
    {
        $entries = [];

        self::each($path, static function (string $name, int $size) use (&$entries): void {
            $entries[$name] = $size;
        });

        return $entries;
    }

    /**
     * Tek bir kaydın içeriği (küçük kayıtlar için; ör. manifest.json).
     */
    public static function read(string $path, string $entry): ?string
    {
        $contents = null;

        self::each($path, static function (string $name, int $size, Closure $copy) use ($entry, &$contents): void {
            if ($name !== $entry) {
                return;
            }

            $memory = fopen('php://memory', 'w+b');

            if ($memory === false) {
                return;
            }

            $copy($memory);
            rewind($memory);
            $contents = (string) stream_get_contents($memory);
            fclose($memory);
        });

        return $contents;
    }

    private static function verifyChecksum(string $header): void
    {
        $stored = (int) octdec(trim(substr($header, 148, 8), "\0 "));
        $computed = array_sum(array_map(ord(...), str_split(substr_replace($header, str_repeat(' ', 8), 148, 8))));

        if ($stored !== $computed) {
            throw new RuntimeException('Arşiv bozuk: kayıt başlığı doğrulanamadı.');
        }
    }
}
