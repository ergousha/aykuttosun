<?php

declare(strict_types=1);

namespace App\Domain\WorkQueue;

/**
 * Kapanma sürelerinin insan okunur Türkçe biçimlendirmesi.
 */
final class WorkQueueDuration
{
    public static function format(?int $seconds): ?string
    {
        if ($seconds === null) {
            return null;
        }

        $seconds = max(0, $seconds);

        if ($seconds < 60) {
            return sprintf('%d sn', $seconds);
        }

        $minutes = intdiv($seconds, 60);

        if ($minutes < 60) {
            return sprintf('%d dk', $minutes);
        }

        $hours = intdiv($minutes, 60);
        $remainingMinutes = $minutes % 60;

        if ($hours < 24) {
            return $remainingMinutes > 0
                ? sprintf('%d saat %d dk', $hours, $remainingMinutes)
                : sprintf('%d saat', $hours);
        }

        $days = intdiv($hours, 24);
        $remainingHours = $hours % 24;

        return $remainingHours > 0
            ? sprintf('%d gün %d saat', $days, $remainingHours)
            : sprintf('%d gün', $days);
    }
}
