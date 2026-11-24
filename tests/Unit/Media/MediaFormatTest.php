<?php

declare(strict_types=1);

use App\Domain\Media\FileSize;
use App\Domain\Media\MediaFormat;
use App\Domain\Media\MediaLimits;
use App\Domain\Media\MediaPath;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Media\Srcset;

test('izinli biçimler içerikten bulunan MIME türüyle eşlenir; diğerleri reddedilir', function (string $mime, ?MediaFormat $format): void {
    expect(MediaFormat::fromDetectedMime($mime))->toBe($format);
})->with([
    ['image/jpeg', MediaFormat::Jpeg],
    ['IMAGE/PNG', MediaFormat::Png],
    ['image/webp', MediaFormat::Webp],
    ['image/avif', MediaFormat::Avif],
    ['application/pdf', MediaFormat::Pdf],
    ['audio/mpeg', MediaFormat::Mp3],
    ['audio/x-m4a', MediaFormat::M4a],
    ['video/mp4', MediaFormat::M4a],
    ['image/svg+xml', null],
    ['image/gif', null],
    ['text/html', null],
    ['text/x-php', null],
    ['application/octet-stream', null],
])->group('TG-SEC-11');

test('biçimin türü, uzantısı, MIME türü ve etiketi', function (): void {
    foreach (MediaFormat::cases() as $format) {
        expect(MediaFormat::fromDetectedMime($format->mimeType()))->toBe($format)
            ->and($format->extension())->toMatch('/^[a-z0-9]{3,4}$/')
            ->and($format->label())->not->toBe('');
    }

    expect(MediaFormat::Jpeg->type())->toBe(MediaType::Image)
        ->and(MediaFormat::Pdf->type())->toBe(MediaType::Pdf)
        ->and(MediaFormat::M4a->type())->toBe(MediaType::Audio)
        ->and(MediaFormat::Avif->publishedImageFormat())->toBe(MediaFormat::Webp)
        ->and(MediaFormat::Png->publishedImageFormat())->toBe(MediaFormat::Png)
        ->and(MediaFormat::acceptedMimeTypes(MediaType::Pdf))->toBe(['application/pdf'])
        ->and(MediaFormat::acceptedMimeTypes(MediaType::Audio))->toContain('audio/mpeg', 'audio/mp4', 'audio/x-m4a')
        ->and(MediaFormat::acceptedMimeTypes())->not->toContain('image/svg+xml');
})->group('TG-SEC-11');

test('roller dosya türünü ve çoklu seçimi belirler', function (): void {
    expect(MediaRole::Cover->mediaType())->toBe(MediaType::Image)
        ->and(MediaRole::Portrait->mediaType())->toBe(MediaType::Image)
        ->and(MediaRole::Audio->mediaType())->toBe(MediaType::Audio)
        ->and(MediaRole::Pdf->mediaType())->toBe(MediaType::Pdf)
        ->and(MediaRole::Image->allowsMultiple())->toBeTrue()
        ->and(MediaRole::Cover->allowsMultiple())->toBeFalse();

    foreach (MediaRole::cases() as $role) {
        expect($role->label())->not->toBe('');
    }

    expect(MediaType::options())->toBe(['image' => 'Görsel', 'audio' => 'Ses', 'pdf' => 'PDF'])
        ->and(MediaStatus::Pending->label())->toBe('İşleniyor')
        ->and(MediaStatus::Ready->color())->toBe('success')
        ->and(MediaStatus::Failed->color())->toBe('danger')
        ->and(MediaStatus::Pending->color())->toBe('warning');
});

test('saklama adı rastgeledir, iki düzeyli dizindedir ve uzantı biçimden gelir', function (): void {
    $first = MediaPath::generate(MediaFormat::Jpeg);
    $second = MediaPath::generate(MediaFormat::Jpeg);

    expect($first)->toMatch('#^([0-9a-f]{2})/([0-9a-f]{2})/\1\2[0-9a-f]{28}\.jpg$#')
        ->and($second)->not->toBe($first)
        ->and(MediaPath::generate(MediaFormat::M4a))->toEndWith('.m4a')
        ->and(MediaPath::variant('ab/cd/abcd1234.jpg', 640, MediaFormat::Webp))->toBe('ab/cd/abcd1234-640.webp')
        ->and(MediaPath::variant('abcd.png', 320, MediaFormat::Webp))->toBe('abcd-320.webp')
        ->and(MediaPath::withFormat('ab/cd/abcd.avif', MediaFormat::Webp))->toBe('ab/cd/abcd.webp')
        ->and(MediaPath::withFormat('abcd.avif', MediaFormat::Webp))->toBe('abcd.webp');
})->group('TG-SEC-12');

test('srcset genişliğe göre sıralanır, tekrarlar atılır, adresteki boşluk ve virgül kodlanır', function (): void {
    expect(Srcset::build([
        ['url' => '/media/a-640.webp', 'width' => 640],
        ['url' => '/media/a-320.webp', 'width' => 320],
        ['url' => '/media/b-320.webp', 'width' => 320],
        ['url' => '', 'width' => 100],
        ['url' => '/media/a b,c.webp', 'width' => 960],
    ]))->toBe('/media/a-320.webp 320w, /media/a-640.webp 640w, /media/a%20b%2Cc.webp 960w')
        ->and(Srcset::build([]))->toBe('');
})->group('TG-APP-19');

test('dosya boyutu ve süre Türkçe biçimde gösterilir', function (): void {
    expect(FileSize::human(0))->toBe('0 bayt')
        ->and(FileSize::human(512))->toBe('512 bayt')
        ->and(FileSize::human(1024))->toBe('1 KB')
        ->and(FileSize::human(1536))->toBe('1,5 KB')
        ->and(FileSize::human(20 * 1024 * 1024))->toBe('20 MB')
        ->and(FileSize::human((int) (2.25 * 1024 * 1024 * 1024)))->toBe('2,3 GB')
        ->and(FileSize::human(1024 ** 5))->toBe('1.024 TB')
        ->and(FileSize::duration(75))->toBe('1:15')
        ->and(FileSize::duration(3725))->toBe('1:02:05')
        ->and(FileSize::duration(-5))->toBe('0:00');
});

test('sınırlar yapılandırmadan okunur; eksik değerler sıfırdır', function (): void {
    $limits = MediaLimits::fromConfig([
        'max_bytes' => ['image' => 100, 'pdf' => '200'],
        'image' => ['max_pixels' => 1000, 'max_side' => '50'],
    ]);

    expect($limits->maxBytesFor(MediaType::Image))->toBe(100)
        ->and($limits->maxBytesFor(MediaType::Pdf))->toBe(200)
        ->and($limits->maxBytesFor(MediaType::Audio))->toBe(0)
        ->and($limits->maxPixels)->toBe(1000)
        ->and($limits->maxSide)->toBe(50)
        ->and(MediaLimits::fromConfig([])->maxPixels)->toBe(0);
});
