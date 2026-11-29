<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Dosya boyutunu Türkçe biçimde gösterir: 512 bayt, 12 KB, 1,5 MB, 2 GB (1024 tabanı).
 */
final class FileSize
{
    private const array UNITS = ['KB', 'MB', 'GB', 'TB'];

    public static function human(int $bytes): string
    {
        if ($bytes < 1024) {
            return max(0, $bytes).' bayt';
        }

        $value = (float) $bytes;
        $unit = '';

        foreach (self::UNITS as $candidate) {
            $value /= 1024;
            $unit = $candidate;

            if ($value < 1024) {
                break;
            }
        }

        $formatted = $value >= 10 ? number_format($value, 0, ',', '.') : number_format($value, 1, ',', '.');

        return preg_replace('/,0$/', '', $formatted).' '.$unit;
    }

    /**
     * Saniyeyi oynatıcı biçiminde gösterir: 75 → 1:15, 3725 → 1:02:05.
     */
    public static function duration(int $seconds): string
    {
        $seconds = max(0, $seconds);
        $hours = intdiv($seconds, 3600);
        $minutes = intdiv($seconds % 3600, 60);
        $rest = $seconds % 60;

        return $hours > 0
            ? sprintf('%d:%02d:%02d', $hours, $minutes, $rest)
            : sprintf('%d:%02d', $minutes, $rest);
    }
}
