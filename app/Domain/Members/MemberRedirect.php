<?php

declare(strict_types=1);

namespace App\Domain\Members;

/**
 * Üye girişi sonrasında yönlendirilecek site içi adresi doğrular (açık yönlendirme saldırılarını engeller).
 */
final class MemberRedirect
{
    public const string DEFAULT_TARGET = '/etkinlikler/tevhidhane';

    public const string FALLBACK_ACCOUNT = '/hesabim';

    /** @var list<string> */
    private const array FORBIDDEN_PREFIXES = [
        '/panel',
        '/cikis',
        '/giris',
        '/kayit',
        '/parola-sifirla',
        '/livewire',
        '/_test',
    ];

    /**
     * Yalnızca tek eğik çizgiyle başlayan güvenli yerel yolları kabul eder; diğerlerinde $fallback döner.
     */
    public static function sanitize(?string $target, string $fallback = self::DEFAULT_TARGET): string
    {
        if ($target === null) {
            return $fallback;
        }

        $target = trim($target);

        if ($target === '' || ! str_starts_with($target, '/') || str_starts_with($target, '//') || str_contains($target, '\\') || preg_match('/[\x00-\x1F\x7F]/', $target) === 1) {
            return $fallback;
        }

        $path = parse_url($target, PHP_URL_PATH);

        if (! is_string($path) || $path === '') {
            return $fallback;
        }

        foreach (self::FORBIDDEN_PREFIXES as $prefix) {
            if ($path === $prefix || str_starts_with($path, $prefix.'/')) {
                return $fallback;
            }
        }

        return $target;
    }
}
