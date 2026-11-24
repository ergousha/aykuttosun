<?php

declare(strict_types=1);

namespace App\Domain\Writings;

use DateTimeInterface;

/**
 * Eski sitenin tarih biçimi (assets/app.js trDate): "25 Ağustos 2026". Saat dilimi dönüşümü yapmaz; gün olarak
 * saklanan tarihler (signed_at) ve İstanbul saatine çevrilmiş anlar için kullanılır.
 */
final class TurkishDate
{
    public const array MONTHS = ['Ocak', 'Şubat', 'Mart', 'Nisan', 'Mayıs', 'Haziran', 'Temmuz', 'Ağustos', 'Eylül', 'Ekim', 'Kasım', 'Aralık'];

    public static function long(DateTimeInterface $date): string
    {
        return (int) $date->format('j').' '.self::MONTHS[(int) $date->format('n') - 1].' '.$date->format('Y');
    }
}
