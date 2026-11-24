<?php

declare(strict_types=1);

use App\Domain\Talks\PlatformLink;

test('platform bağlantıları yalnızca https ve kendi alan adında kabul edilir', function (PlatformLink $link, string $url, bool $valid): void {
    expect($link->isValid($url))->toBe($valid);
})->with([
    [PlatformLink::Spotify, 'https://open.spotify.com/show/28Wk9dmuj7MA64AMIuGOdL', true],
    [PlatformLink::Spotify, '  https://open.spotify.com/show/28Wk9dmuj7MA64AMIuGOdL  ', true],
    [PlatformLink::Spotify, 'http://open.spotify.com/show/28Wk9dmuj7MA64AMIuGOdL', false],
    [PlatformLink::Spotify, 'https://open.spotify.com.ornek.com/show/x', false],
    [PlatformLink::Spotify, 'https://open.spotify.com', false],
    [PlatformLink::Spotify, 'https://open.spotify.com/', false],
    [PlatformLink::Spotify, 'https://podcasts.apple.com/us/podcast/x/id1', false],
    [PlatformLink::Spotify, 'javascript:alert(1)', false],
    [PlatformLink::Spotify, 'open.spotify.com/show/x', false],
    [PlatformLink::ApplePodcasts, 'https://podcasts.apple.com/us/podcast/mesnev%C3%AE-i-%C5%9Ferif-sohbetleri/id6818779770', true],
    [PlatformLink::ApplePodcasts, 'https://kullanici@podcasts.apple.com/us/podcast/x/id1', false],
    [PlatformLink::ApplePodcasts, 'https://podcasts.apple.com:444/us/podcast/x/id1', false],
    [PlatformLink::ApplePodcasts, 'https://podcasts.apple.com/us/podcast/a b', false],
    [PlatformLink::ApplePodcasts, 'https://podcasts.apple.com/us/podcast/"><script>', false],
    [PlatformLink::YouTubeChannel, 'https://www.youtube.com/@aykuttosunofficial', true],
    [PlatformLink::YouTubeChannel, 'https://youtube.com/channel/UCxBQi6mM1gUBe0Xc35Gh5_w', true],
    [PlatformLink::YouTubeChannel, 'https://youtu.be/dQw4w9WgXcQ', false],
    [PlatformLink::YouTubeChannel, 'https://www.youtube.com.ornek.com/@x', false],
    [PlatformLink::YouTubeChannel, 'https://'.str_repeat('a', 10).'.youtube.com/@x', false],
])->group('TG-APP-13');

test('boş bağlantı geçerlidir ve null olarak temizlenir', function (?string $value): void {
    expect(PlatformLink::Spotify->isValid($value))->toBeTrue()
        ->and(PlatformLink::clean($value))->toBeNull();
})->with([null, '', "  \n"])->group('TG-APP-13');

test('çok uzun bağlantı reddedilir; hata iletisi Türkçe ve platforma özeldir', function (): void {
    expect(PlatformLink::Spotify->isValid('https://open.spotify.com/show/'.str_repeat('a', PlatformLink::MAX_LENGTH)))->toBeFalse()
        ->and(PlatformLink::ApplePodcasts->errorMessage())->toContain('Apple Podcasts bağlantısı https ile başlamalı')
        ->toContain('podcasts.apple.com')
        ->and(PlatformLink::YouTubeChannel->label())->toBe('YouTube kanalı')
        ->and(PlatformLink::Spotify->example())->toStartWith('https://open.spotify.com/');
})->group('TG-APP-13');
