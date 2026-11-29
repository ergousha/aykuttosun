<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use Carbon\CarbonImmutable;

/**
 * Eski içeriklerin yayın tarihleri (yalnızca kayıt ilk kez oluşturulurken yazılır; K-D4-03). Eski sitede yayın tarihi
 * yalnızca makalelerde vardı; diğerleri için modüllerin tohumlarıyla aynı sabit geçmiş anlar kullanılır, böylece
 * sıralama ve JSON-LD her ortamda aynıdır ve tohumla kurulmuş geliştirme verisi aktarımla çakışmaz.
 */
final class LegacyPublication
{
    public const string TIMEZONE = 'Europe/Istanbul';

    /** Tarihsiz eski içerik (seriler, sayfalar, denemeler) */
    public const string DEFAULT_AT = '2026-01-01 09:00:00';

    /** Denemeler (YazilarSeeder ile aynı) */
    public const string ESSAY_AT = '2026-06-01 09:00:00';

    public static function at(string $istanbulDateTime): CarbonImmutable
    {
        return CarbonImmutable::parse($istanbulDateTime, self::TIMEZONE)->utc();
    }

    /**
     * Makale: tarih (YYYY-MM-DD) 09:00 İstanbul.
     */
    public static function article(?string $date): CarbonImmutable
    {
        return $date !== null && preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) === 1 ? self::at($date.' 09:00:00') : self::at(self::DEFAULT_AT);
    }

    /**
     * Şiir: imzadaki tarih öğlen (PoemSeeder ile aynı), yoksa eski sıraya göre 2026-07-01'den sonraki gün.
     */
    public static function poem(?string $signatureDate, int $sortOrder): CarbonImmutable
    {
        return $signatureDate !== null ? self::at($signatureDate.' 12:00:00') : self::at('2026-07-01 12:00:00')->addDays($sortOrder);
    }

    /**
     * Eser: KulliyatSeeder ile aynı (2026-01-01 09:00 + seri numarası kadar gün).
     */
    public static function book(int $number): CarbonImmutable
    {
        return self::at(self::DEFAULT_AT)->addDays($number);
    }
}
