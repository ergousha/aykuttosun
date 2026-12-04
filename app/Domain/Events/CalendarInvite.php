<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Carbon\CarbonImmutable;

/**
 * Onay ve saat değişikliği e-postalarına eklenen RFC 5545 (.ics) takvim daveti üreticisi (#65).
 * Ham Zoom bağlantısı, Meeting ID veya şifre hiçbir zaman eklenmez; yalnızca aykuttosun.org Tevhidhâne adresi yazılır.
 */
final class CalendarInvite
{
    public static function build(
        int $eventId,
        string $title,
        CarbonImmutable $startsAt,
        ?CarbonImmutable $endsAt,
        string $location,
        string $pageUrl,
        ?string $note = null,
        ?CarbonImmutable $now = null,
    ): string {
        $startUtc = $startsAt->utc();
        $endUtc = ($endsAt ?? $startUtc->addMinutes(EventSchedule::OPEN_ENDED_MINUTES))->utc();
        $stampUtc = ($now ?? CarbonImmutable::now())->utc();

        $descriptionLines = ['Etkinlik sayfası: '.$pageUrl];

        if ($note !== null && trim($note) !== '') {
            $descriptionLines[] = '';
            $descriptionLines[] = trim($note);
        }

        $lines = [
            'BEGIN:VCALENDAR',
            'VERSION:2.0',
            'PRODID:-//Aykut Tosun//Tevhidhane//TR',
            'CALSCALE:GREGORIAN',
            'METHOD:PUBLISH',
            'BEGIN:VEVENT',
            'UID:etkinlik-'.$eventId.'@aykuttosun.org',
            'DTSTAMP:'.$stampUtc->format('Ymd\THis\Z'),
            'DTSTART:'.$startUtc->format('Ymd\THis\Z'),
            'DTEND:'.$endUtc->format('Ymd\THis\Z'),
            'SUMMARY:'.self::escape($title),
            'LOCATION:'.self::escape($location),
            'URL:'.$pageUrl,
            'DESCRIPTION:'.self::escape(implode("\n", $descriptionLines)),
            'END:VEVENT',
            'END:VCALENDAR',
        ];

        return implode("\r\n", $lines)."\r\n";
    }

    private static function escape(string $value): string
    {
        $normalized = str_replace(["\r\n", "\r"], "\n", trim($value));

        return str_replace(['\\', ';', ',', "\n"], ['\\\\', '\;', '\,', '\n'], $normalized);
    }
}
