<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Zamanlanmış gönderimin anı (İG §4.7.4 "dersten 1 saat veya 30 dakika önce"): etkinlik başlangıcından N dakika önce
 * veya belirli bir an. Geçmiş an kabul edilmez (o hâlde "Şimdi gönder" kullanılır).
 */
final class SendTiming
{
    public const int MAX_OFFSET_MINUTES = 7 * 24 * 60;

    public static function beforeStart(DateTimeInterface $startsAt, int $minutes): CarbonImmutable
    {
        return CarbonImmutable::instance($startsAt)->subMinutes(max(0, $minutes));
    }

    /**
     * @return string|null Türkçe hata; uygunsa null
     */
    public static function problem(DateTimeInterface $at, DateTimeInterface $now): ?string
    {
        if (CarbonImmutable::instance($at)->lessThanOrEqualTo($now)) {
            return 'Gönderim anı geçmişte kalıyor; "Şimdi gönder" seçeneğini kullanın.';
        }

        return null;
    }

    public static function offsetProblem(int $minutes): ?string
    {
        return $minutes < 0 || $minutes > self::MAX_OFFSET_MINUTES ? 'Süre 0 ile 10080 dakika arasında olmalıdır.' : null;
    }
}
