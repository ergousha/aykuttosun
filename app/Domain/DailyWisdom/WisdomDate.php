<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

use Carbon\CarbonImmutable;
use DateTimeInterface;
use InvalidArgumentException;

/**
 * Günlük hikmetin "gün"ü (TG-APP-06): takvim İstanbul gününe göre çalışır, uygulama ve veritabanı UTC'dir
 * (plan §4.1). Gün "Y-m-d" dizgisidir; saat dilimi varsayılanı config('app.display_timezone') ile aynıdır.
 */
final class WisdomDate
{
    public const string TIMEZONE = 'Europe/Istanbul';

    public const string FORMAT = 'Y-m-d';

    /**
     * Verilen anın (ör. Carbon::now()) İstanbul günü.
     */
    public static function today(DateTimeInterface $now, string $timezone = self::TIMEZONE): string
    {
        return CarbonImmutable::instance($now)->setTimezone($timezone)->format(self::FORMAT);
    }

    /**
     * Günün başladığı an (İstanbul gece yarısı), UTC olarak.
     */
    public static function startOf(string $date, string $timezone = self::TIMEZONE): CarbonImmutable
    {
        return self::parse($date, $timezone)->utc();
    }

    /**
     * Verilen andan sonraki ilk İstanbul gece yarısı (UTC): ana sayfanın kendiliğinden değiştiği an.
     */
    public static function nextMidnight(DateTimeInterface $now, string $timezone = self::TIMEZONE): CarbonImmutable
    {
        return self::startOf(self::addDays(self::today($now, $timezone), 1), $timezone);
    }

    public static function addDays(string $date, int $days): string
    {
        return self::parse($date, 'UTC')->addDays($days)->format(self::FORMAT);
    }

    /**
     * 1970-01-01'den bu yana geçen gün sayısı (günün sözü seçicisinin tohumu).
     */
    public static function dayNumber(string $date): int
    {
        return intdiv(self::parse($date, 'UTC')->getTimestamp(), 86400);
    }

    public static function isValid(string $date): bool
    {
        if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return false;
        }

        [$year, $month, $day] = array_map(intval(...), explode('-', $date));

        return checkdate($month, $day, $year);
    }

    private static function parse(string $date, string $timezone): CarbonImmutable
    {
        $parsed = self::isValid($date) ? CarbonImmutable::createFromFormat('!'.self::FORMAT, $date, $timezone) : null;

        if (! $parsed instanceof CarbonImmutable) {
            throw new InvalidArgumentException('Geçersiz gün: '.$date);
        }

        return $parsed;
    }
}
