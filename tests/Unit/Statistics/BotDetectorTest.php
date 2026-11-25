<?php

declare(strict_types=1);

use App\Domain\Statistics\BotDetector;

/*
| Okunma sayacının bot ayıklaması (TG-APP-25, docs/kararlar.md K-D3-01): kullanıcı aracısı yalnızca bu karar için
| okunur, saklanmaz.
*/

test('gerçek tarayıcılar sayılır', function (string $agent): void {
    expect(BotDetector::isBot($agent))->toBeFalse();
})->with([
    'chrome' => ['Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36'],
    'safari ios' => ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_1 like Mac OS X) AppleWebKit/605.1.15 (KHTML, like Gecko) Version/18.1 Mobile/15E148 Safari/604.1'],
    'firefox' => ['Mozilla/5.0 (X11; Linux x86_64; rv:133.0) Gecko/20100101 Firefox/133.0'],
    'samsung' => ['Mozilla/5.0 (Linux; Android 14; SM-S918B) AppleWebKit/537.36 (KHTML, like Gecko) SamsungBrowser/26.0 Chrome/122.0.0.0 Mobile Safari/537.36'],
    'opera eski' => ['Opera/9.80 (Windows NT 6.1; U; tr) Presto/2.12.388 Version/12.18'],
])->group('TG-APP-25');

test('botlar, önizleyiciler, otomasyon ve tarayıcı olmayan istemciler sayılmaz', function (?string $agent): void {
    expect(BotDetector::isBot($agent))->toBeTrue();
})->with([
    'boş' => [null],
    'kısa' => ['Mozilla/5.0'],
    'googlebot' => ['Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)'],
    'bingbot' => ['Mozilla/5.0 (compatible; bingbot/2.0; +http://www.bing.com/bingbot.htm)'],
    'yandex' => ['Mozilla/5.0 (compatible; YandexBot/3.0; +http://yandex.com/bots)'],
    'facebook' => ['facebookexternalhit/1.1 (+http://www.facebook.com/externalhit_uatext.php)'],
    'whatsapp' => ['WhatsApp/2.23.20.0 A'],
    'telegram' => ['TelegramBot (like TwitterBot)'],
    'headless' => ['Mozilla/5.0 (X11; Linux x86_64) AppleWebKit/537.36 (KHTML, like Gecko) HeadlessChrome/131.0.0.0 Safari/537.36'],
    'lighthouse' => ['Mozilla/5.0 (Linux; Android 11; moto g power (2022)) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Mobile Safari/537.36 Chrome-Lighthouse'],
    'curl' => ['curl/8.5.0'],
    'python' => ['python-requests/2.32.3'],
    'go' => ['Go-http-client/2.0'],
    'symfony test' => ['Symfony'],
])->group('TG-APP-25');

test('tarayıcının önceden getirme istekleri sayılmaz', function (array $headers, bool $prefetch): void {
    expect(BotDetector::isPrefetch($headers))->toBe($prefetch);
})->with([
    'chrome prefetch' => [['sec-purpose' => 'prefetch'], true],
    'prerender' => [['sec-purpose' => 'prefetch;prerender'], true],
    'eski purpose' => [['purpose' => 'prefetch'], true],
    'firefox' => [['x-moz' => 'prefetch'], true],
    'normal' => [['sec-purpose' => null, 'purpose' => null], false],
    'başlıksız' => [[], false],
])->group('TG-APP-25');
