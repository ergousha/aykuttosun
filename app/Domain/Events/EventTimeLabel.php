<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Etkinlik tarihinin eski sitedeki gösterimi (assets/app.js P.etkinlikler): tarih kutusunda gün ("25"), kısa ay ve
 * yıl ("Kas 2026"); altta "Çarşamba · 22:00–23:30 · YouTube". Anlar gösterim saat dilimine (Europe/Istanbul)
 * çevrilir; bitiş başka güne taşsa da yalnızca saati yazılır (eski site gibi).
 */
final readonly class EventTimeLabel
{
    public const array MONTHS_SHORT = ['Oca', 'Şub', 'Mar', 'Nis', 'May', 'Haz', 'Tem', 'Ağu', 'Eyl', 'Eki', 'Kas', 'Ara'];

    public const array MONTHS = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

    public const array WEEKDAYS = ['Pazar', 'Pazartesi', 'Salı', 'Çarşamba', 'Perşembe', 'Cuma', 'Cumartesi'];

    public CarbonImmutable $startsAt;

    public ?CarbonImmutable $endsAt;

    public function __construct(DateTimeInterface $startsAt, ?DateTimeInterface $endsAt, string $timezone)
    {
        $this->startsAt = CarbonImmutable::instance($startsAt)->setTimezone($timezone);
        $this->endsAt = $endsAt instanceof DateTimeInterface ? CarbonImmutable::instance($endsAt)->setTimezone($timezone) : null;
    }

    /** "25" */
    public function day(): string
    {
        return $this->startsAt->format('j');
    }

    /** "Kas 2026" */
    public function monthYear(): string
    {
        return self::MONTHS_SHORT[$this->startsAt->month - 1].' '.$this->startsAt->year;
    }

    /** "Çarşamba" */
    public function weekday(): string
    {
        return self::WEEKDAYS[$this->startsAt->dayOfWeek];
    }

    /** "22:00–23:30" (bitiş yoksa "22:00") */
    public function timeRange(): string
    {
        return $this->startsAt->format('H:i').($this->endsAt instanceof CarbonImmutable ? '–'.$this->endsAt->format('H:i') : '');
    }

    /** "25 Kasım 2026 Çarşamba" */
    public function longDate(): string
    {
        return $this->day().' '.self::MONTHS[$this->startsAt->month - 1].' '.$this->startsAt->year.' '.$this->weekday();
    }

    /** "Çarşamba · 22:00–23:30 · YouTube" */
    public function summary(string $place): string
    {
        return $this->weekday().' · '.$this->timeRange().' · '.$place;
    }
}
