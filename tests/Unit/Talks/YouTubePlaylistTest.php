<?php

declare(strict_types=1);

use App\Domain\Talks\YouTubePlaylist;

const MESNEVI_LIST = 'PLXLDvSYk5cfEhlRs2oj435HOGwEcL_6Ht';

test('liste kimliği olduğu gibi kabul edilir (eski sitenin kısa kimlikleri dahil)', function (string $id): void {
    expect(YouTubePlaylist::parse($id))->toBe($id)
        ->and(YouTubePlaylist::parse("  {$id}\n"))->toBe($id)
        ->and(YouTubePlaylist::isValidId($id))->toBeTrue();
})->with([
    MESNEVI_LIST,
    'PLdf2b279aOWQ',
    'PLcmQMVvPYSZw',
    'OLAK5uy_kXhGYyb0bKOdDdgvmSj2kGwh2T6ZhP2Ys',
    'UUxBQi6mM1gUBe0Xc35Gh5_w',
    'RDGMEMQ1dJ7wXfLlqCjwV0xfSNbA',
])->group('TG-APP-13');

test('listenin her adres biçiminden kimlik çıkarılır', function (string $url): void {
    expect(YouTubePlaylist::parse($url))->toBe(MESNEVI_LIST);
})->with([
    'https://www.youtube.com/playlist?list='.MESNEVI_LIST,
    'https://youtube.com/playlist?list='.MESNEVI_LIST.'&si=AbCdEf123',
    'http://www.youtube.com/playlist?list='.MESNEVI_LIST,
    'https://m.youtube.com/playlist?list='.MESNEVI_LIST,
    'https://music.youtube.com/playlist?list='.MESNEVI_LIST,
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ&list='.MESNEVI_LIST.'&index=3',
    'https://youtu.be/dQw4w9WgXcQ?list='.MESNEVI_LIST,
    'https://www.youtube-nocookie.com/embed/videoseries?list='.MESNEVI_LIST,
    'https://www.youtube.com/embed/videoseries?list='.MESNEVI_LIST,
    'www.youtube.com/playlist?list='.MESNEVI_LIST,
    'youtube.com/playlist?list='.MESNEVI_LIST,
    'HTTPS://WWW.YOUTUBE.COM/playlist?list='.MESNEVI_LIST,
])->group('TG-APP-13');

test('YouTube dışı alan adları reddedilir', function (string $url): void {
    expect(YouTubePlaylist::parse($url))->toBeNull()
        ->and(YouTubePlaylist::isAcceptable($url))->toBeFalse();
})->with([
    'https://ornek.com/playlist?list='.MESNEVI_LIST,
    'https://youtube.com.ornek.com/playlist?list='.MESNEVI_LIST,
    'https://kotuyoutube.com/playlist?list='.MESNEVI_LIST,
    'https://www.youtube.com@ornek.com/playlist?list='.MESNEVI_LIST,
    'https://kullanici:parola@www.youtube.com/playlist?list='.MESNEVI_LIST,
    'https://www.youtube.com:8443/playlist?list='.MESNEVI_LIST,
    'ftp://www.youtube.com/playlist?list='.MESNEVI_LIST,
    'javascript:alert(1)//www.youtube.com/playlist?list='.MESNEVI_LIST,
    '//www.youtube.com/playlist?list='.MESNEVI_LIST,
])->group('TG-APP-13');

test('geçersiz kimlikler ve listesiz adresler reddedilir', function (string $input): void {
    expect(YouTubePlaylist::parse($input))->toBeNull()
        ->and(YouTubePlaylist::isAcceptable($input))->toBeFalse();
})->with([
    'merhaba',
    'PL',
    'PLkisa',
    'WLxxxxxxxxxxxxxx',
    'LLxxxxxxxxxxxxxxxxxxxxxx',
    'PL"><script>alert(1)</script>',
    'PLXLDvSYk5cf Ehlrs2oj435',
    'PL'.str_repeat('a', 63),
    'https://www.youtube.com/watch?v=dQw4w9WgXcQ',
    'https://www.youtube.com/playlist?list=merhaba',
    'https://www.youtube.com/playlist?list[]='.MESNEVI_LIST,
    'https://www.youtube.com/@aykuttosunofficial',
    'https://www.youtube.com/playlist?list='.MESNEVI_LIST.str_repeat('&x=1', 600),
])->group('TG-APP-13');

test('boş değer "liste yok"tur ve kabul edilir', function (?string $input): void {
    expect(YouTubePlaylist::parse($input))->toBeNull()
        ->and(YouTubePlaylist::isAcceptable($input))->toBeTrue();
})->with([null, '', '   '])->group('TG-APP-13');

test('oynatma listesi ve gizlilik kipindeki gömme adresleri', function (): void {
    expect(YouTubePlaylist::playlistUrl(MESNEVI_LIST))->toBe('https://www.youtube.com/playlist?list='.MESNEVI_LIST)
        ->and(YouTubePlaylist::embedUrl(MESNEVI_LIST))->toBe('https://www.youtube-nocookie.com/embed/videoseries?list='.MESNEVI_LIST.'&autoplay=1&rel=0');
})->group('TG-APP-13');
