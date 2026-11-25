<?php

declare(strict_types=1);

namespace App\Domain\Statistics;

/**
 * Okunma sayacının dışarıda tuttuğu istekler (TG-APP-25, docs/kararlar.md K-D3-01). Sezgiseldir: tarayıcı gibi
 * görünen ama kendini gizleyen botlar sayılabilir. Kullanıcı aracısı yalnızca bu karar için okunur, saklanmaz.
 *
 * Bot sayılanlar: boş veya çok kısa kullanıcı aracısı; bilinen tarayıcı ön ekiyle ("Mozilla/", "Opera/") başlamayan
 * her şey (curl, wget, python-requests, Go-http-client, Java, okhttp, axios …); tarayıcı ön ekli olsa da bot, tarayıcı
 * otomasyonu veya önizleme belirten sözcük taşıyanlar (Googlebot, bingbot, facebookexternalhit, WhatsApp,
 * Lighthouse, HeadlessChrome …). Tarayıcının önceden getirme (prefetch/prerender) istekleri de sayılmaz.
 */
final class BotDetector
{
    /** Tarayıcı ön ekli kullanıcı aracılarında bot belirten parçalar (küçük harf). */
    public const array MARKERS = [
        'bot', 'crawl', 'spider', 'slurp', 'scrape', 'fetch', 'preview', 'monitor', 'checker', 'validator',
        'headless', 'phantomjs', 'selenium', 'puppeteer', 'playwright', 'lighthouse', 'pagespeed', 'gtmetrix',
        'pingdom', 'uptime', 'facebookexternalhit', 'facebookcatalog', 'whatsapp', 'telegram', 'skype', 'discord',
        'embedly', 'quora link', 'vkshare', 'w3c_', 'archive.org', 'ia_archiver', 'bingpreview', 'yahoo! slurp',
        'mediapartners', 'adsbot', 'apis-google', 'google-inspectiontool', 'feedfetcher', 'python', 'curl', 'wget',
    ];

    /** Gerçek tarayıcıların kullanıcı aracısı ön ekleri. */
    public const array BROWSER_PREFIXES = ['mozilla/', 'opera/'];

    public static function isBot(?string $userAgent): bool
    {
        $agent = strtolower(trim((string) $userAgent));

        if (strlen($agent) < 20) {
            return true;
        }
        $browserLike = array_any(self::BROWSER_PREFIXES, fn (string $prefix): bool => str_starts_with($agent, $prefix));

        if (! $browserLike) {
            return true;
        }

        return array_any(self::MARKERS, fn (string $marker): bool => str_contains($agent, $marker));
    }

    /**
     * Tarayıcının önceden getirme isteği mi? (Sec-Purpose / Purpose / X-Moz / X-Purpose başlıkları)
     *
     * @param  array<string, string|null>  $headers  küçük harfli başlık adı → değer
     */
    public static function isPrefetch(array $headers): bool
    {
        foreach (['sec-purpose', 'purpose', 'x-purpose', 'x-moz'] as $name) {
            $value = strtolower((string) ($headers[$name] ?? ''));

            if (str_contains($value, 'prefetch') || str_contains($value, 'prerender') || str_contains($value, 'preview')) {
                return true;
            }
        }

        return false;
    }
}
