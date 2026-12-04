<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Throwable;

/**
 * E-posta hata özetinden kişisel verileri (e-posta adresi, telefon, gizli URL sorgusu) temizler (#65, TG-SEC-13).
 */
final class EmailErrorSummary
{
    public const int MAX_LENGTH = 240;

    public static function fromThrowable(Throwable $exception): string
    {
        return self::sanitize($exception->getMessage());
    }

    public static function sanitize(string $message): string
    {
        $clean = trim((string) preg_replace('/\s+/u', ' ', $message));

        if ($clean === '') {
            return 'E-posta gönderilemedi.';
        }

        // E-posta adresleri, telefon benzeri uzun rakam dizileri ve URL sorgu parametrelerini gizle.
        $clean = (string) preg_replace('/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i', '[eposta]', $clean);
        $clean = (string) preg_replace('/(?:\+?\d[\d\s\-()]{7,}\d)/', '[telefon]', $clean);
        $clean = (string) preg_replace('/(https?:\/\/[^\s?]+)\?[^\s]+/i', '$1?[gizli]', $clean);

        if (mb_strlen($clean) > self::MAX_LENGTH) {
            return mb_substr($clean, 0, self::MAX_LENGTH - 1).'…';
        }

        return $clean;
    }
}
