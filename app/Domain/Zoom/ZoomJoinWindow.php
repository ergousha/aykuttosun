<?php

declare(strict_types=1);

namespace App\Domain\Zoom;

use App\Domain\Events\EventSchedule;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * 15 dk öncesi "Katıl" penceresi, tk belirteç ayrıştırması ve uygulama içi WebView tespiti (#66).
 */
final readonly class ZoomJoinWindow
{
    public const int DEFAULT_MINUTES = 15;

    public const int MIN_MINUTES = 0;

    public const int MAX_MINUTES = 180;

    public const string STATE_OPEN = 'open';

    public const string STATE_EARLY = 'early';

    public const string STATE_ENDED = 'ended';

    public const string STATE_CANCELLED = 'cancelled';

    private const array WEBVIEW_SIGNATURES = [
        'fban',
        'fbav',
        'fb_iab',
        'instagram',
        'whatsapp',
        'line/',
        'micromessenger',
        'snapchat',
        'tiktok',
        'bytedance',
        'musical_ly',
        'linkedinapp',
        'twitter',
        'gsa/',
        '; wv)',
        'webview',
    ];

    public static function clampMinutes(int $minutes): int
    {
        return min(self::MAX_MINUTES, max(self::MIN_MINUTES, $minutes));
    }

    public static function opensAt(EventSchedule $schedule, int $windowMinutes = self::DEFAULT_MINUTES): CarbonImmutable
    {
        return $schedule->startsAt->subMinutes(self::clampMinutes($windowMinutes));
    }

    public static function state(
        EventSchedule $schedule,
        bool $cancelled,
        int $windowMinutes,
        DateTimeInterface $now,
    ): string {
        if ($cancelled) {
            return self::STATE_CANCELLED;
        }

        if ($schedule->isOver($now)) {
            return self::STATE_ENDED;
        }

        $utcNow = CarbonImmutable::instance($now)->utc();

        if ($utcNow < self::opensAt($schedule, $windowMinutes)) {
            return self::STATE_EARLY;
        }

        return self::STATE_OPEN;
    }

    public static function isOpen(
        EventSchedule $schedule,
        bool $cancelled,
        int $windowMinutes,
        DateTimeInterface $now,
    ): bool {
        return self::state($schedule, $cancelled, $windowMinutes, $now) === self::STATE_OPEN;
    }

    public static function secondsUntilOpen(
        EventSchedule $schedule,
        int $windowMinutes,
        DateTimeInterface $now,
    ): int {
        $opensAt = self::opensAt($schedule, $windowMinutes);
        $utcNow = CarbonImmutable::instance($now)->utc();

        return max(0, $opensAt->getTimestamp() - $utcNow->getTimestamp());
    }

    /**
     * Zoom Registrants API'nin döndürdüğü kişiye özel `join_url` içinden `?tk=...` parametresini ayrıştırır.
     */
    public static function extractTk(?string $joinUrl): ?string
    {
        if (! is_string($joinUrl) || trim($joinUrl) === '') {
            return null;
        }

        $query = parse_url($joinUrl, PHP_URL_QUERY);

        if (! is_string($query) || $query === '') {
            return null;
        }

        $params = [];
        parse_str($query, $params);
        $tk = $params['tk'] ?? null;

        if (! is_string($tk)) {
            return null;
        }

        $tk = trim($tk);

        return $tk === '' ? null : $tk;
    }

    /**
     * E-posta ve sosyal medya uygulama içi tarayıcılarını (WebView) kullanıcı aracısından tespit eder.
     */
    public static function isInAppBrowser(?string $userAgent): bool
    {
        if (! is_string($userAgent) || trim($userAgent) === '') {
            return false;
        }

        $ua = strtolower($userAgent);

        foreach (self::WEBVIEW_SIGNATURES as $signature) {
            if (str_contains($ua, $signature)) {
                return true;
            }
        }

        // iOS WKWebView: AppleWebKit + Mobile içerir ama Safari/, CriOS/, FxiOS/, EdgiOS/ içermez.
        return str_contains($ua, 'applewebkit')
            && (str_contains($ua, 'iphone') || str_contains($ua, 'ipad') || str_contains($ua, 'ipod'))
            && ! str_contains($ua, 'safari/')
            && ! str_contains($ua, 'crios/')
            && ! str_contains($ua, 'fxios/')
            && ! str_contains($ua, 'edgios/');
    }
}
