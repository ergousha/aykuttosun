<?php

declare(strict_types=1);

use App\Domain\Media\FileInspector;
use App\Domain\Media\InspectedFile;
use App\Domain\Media\MediaFormat;
use App\Domain\Media\MediaLimits;
use App\Domain\Media\MediaType;
use App\Domain\Media\PolyglotScanner;
use App\Domain\Media\RejectedUpload;
use Tests\Support\Media\MediaFixtures;

beforeEach(function (): void {
    $this->fixtures = new MediaFixtures;
    $this->inspector = new FileInspector(new MediaLimits(
        ['image' => 1024 * 1024, 'pdf' => 1024 * 1024, 'audio' => 1024 * 1024],
        maxPixels: 1_000_000,
        maxSide: 2000,
    ));
});

afterEach(function (): void {
    $this->fixtures->cleanup();
});

test('izinli türler içerikten tanınır ve ölçüleri okunur', function (): void {
    $jpeg = $this->inspector->inspect($this->fixtures->jpeg(64, 48, gps: true));
    $mp3 = $this->inspector->inspect($this->fixtures->mp3(seconds: 3.0));
    $m4a = $this->inspector->inspect($this->fixtures->m4a(seconds: 5.0));
    $isom = $this->inspector->inspect($this->fixtures->m4a(seconds: 5.0, brand: 'isom', name: 'isom.m4a'));

    expect($jpeg->format)->toBe(MediaFormat::Jpeg)
        ->and($jpeg->type())->toBe(MediaType::Image)
        ->and([$jpeg->width, $jpeg->height])->toBe([64, 48])
        ->and($this->inspector->inspect($this->fixtures->png())->format)->toBe(MediaFormat::Png)
        ->and($this->inspector->inspect($this->fixtures->webp())->format)->toBe(MediaFormat::Webp)
        ->and($this->inspector->inspect($this->fixtures->avif())->format)->toBe(MediaFormat::Avif)
        ->and($this->inspector->inspect($this->fixtures->pdf())->format)->toBe(MediaFormat::Pdf)
        ->and($mp3->format)->toBe(MediaFormat::Mp3)
        ->and($mp3->audio?->seconds())->toBe(3)
        ->and($m4a->format)->toBe(MediaFormat::M4a)
        ->and($m4a->audio?->seconds())->toBe(5)
        ->and($isom->format)->toBe(MediaFormat::M4a);
})->group('TG-SEC-11');

test('uzantı ne olursa olsun tür içerikten belirlenir', function (): void {
    $pngNamedPdf = $this->fixtures->write('gorsel-adi.pdf', (string) file_get_contents($this->fixtures->png()));
    $pdfNamedMp3 = $this->fixtures->write('pdf-adi.mp3', (string) file_get_contents($this->fixtures->pdf()));

    expect($this->inspector->inspect($pngNamedPdf)->format)->toBe(MediaFormat::Png)
        ->and($this->inspector->inspect($pdfNamedMp3)->format)->toBe(MediaFormat::Pdf);
})->group('TG-SEC-11');

test('tehlikeli veya izinsiz dosyalar reddedilir', function (string $fixture, string $message): void {
    $path = match ($fixture) {
        'phpAsJpeg' => $this->fixtures->phpAsJpeg(),
        'htmlAsPdf' => $this->fixtures->htmlAsPdf(),
        'jpegWithPhp' => $this->fixtures->jpegWithPhp(),
        'pdfWithHtml' => $this->fixtures->pdfWithHtml(),
        'svg' => $this->fixtures->svg(),
        'svgAsJpeg' => $this->fixtures->svgAsJpeg(),
        'gif' => $this->fixtures->gif(),
        'm4aVideo' => $this->fixtures->m4a(video: true),
        'id3Only' => $this->fixtures->mp3WithoutFrames(),
    };

    expect(fn () => $this->inspector->inspect($path))->toThrow(RejectedUpload::class, $message);
})->with([
    '.jpg uzantılı PHP betiği' => ['phpAsJpeg', 'Bu dosya türü yüklenemez (text/x-php)'],
    '.pdf uzantılı HTML' => ['htmlAsPdf', 'Bu dosya türü yüklenemez (text/html)'],
    'sonuna PHP eklenmiş JPEG' => ['jpegWithPhp', 'betik veya HTML kodu bulundu'],
    'içinde HTML olan PDF' => ['pdfWithHtml', 'betik veya HTML kodu bulundu'],
    'SVG' => ['svg', 'SVG dosyaları güvenlik nedeniyle yüklenemez'],
    '.jpg uzantılı SVG' => ['svgAsJpeg', 'SVG dosyaları'],
    'GIF' => ['gif', 'Bu dosya türü yüklenemez (image/gif)'],
    'görüntü izli MP4' => ['m4aVideo', 'Görüntü içeren dosyalar yüklenemez'],
    'çerçevesiz MP3' => ['id3Only', 'Ses dosyası okunamadı'],
])->group('TG-SEC-11');

test('boş, okunamayan ve bozuk görsel dosyaları reddedilir', function (): void {
    $empty = $this->fixtures->write('bos.jpg', '');
    $badHeader = $this->fixtures->zeroSizePng();

    expect(fn () => $this->inspector->inspect($empty))->toThrow(RejectedUpload::class, 'Dosya boş.')
        ->and(fn () => $this->inspector->inspect('/yok/dosya.jpg'))->toThrow(RejectedUpload::class, 'Dosya okunamadı.')
        ->and(fn () => $this->inspector->inspect($badHeader))->toThrow(RejectedUpload::class, 'Görsel okunamadı');
})->group('TG-SEC-11');

test('tür başına boyut sınırı ve piksel sınırı uygulanır', function (): void {
    $small = new FileInspector(new MediaLimits(['image' => 100, 'pdf' => 1_000_000, 'audio' => 1_000_000], 1_000_000, 2000));
    $pixels = new FileInspector(new MediaLimits(['image' => 1_000_000, 'pdf' => 1, 'audio' => 1], 1000, 2000));
    $side = new FileInspector(new MediaLimits(['image' => 1_000_000, 'pdf' => 1, 'audio' => 1], 1_000_000, 50));

    expect(fn (): InspectedFile => $small->inspect($this->fixtures->jpeg()))->toThrow(RejectedUpload::class, 'Görsel dosyaları en fazla 100 bayt olabilir.')
        ->and($small->inspect($this->fixtures->pdf())->format)->toBe(MediaFormat::Pdf)
        ->and(fn (): InspectedFile => $pixels->inspect($this->fixtures->jpeg(64, 48)))->toThrow(RejectedUpload::class, 'Görsel çok büyük (64 × 48 piksel)')
        ->and(fn (): InspectedFile => $side->inspect($this->fixtures->jpeg(64, 10)))->toThrow(RejectedUpload::class, 'kenar başına 50 piksel')
        ->and(fn (): InspectedFile => $pixels->inspect($this->fixtures->pdf()))->toThrow(RejectedUpload::class, 'PDF dosyaları en fazla 1 bayt');
})->group('TG-SEC-11');

test('gömülü kod taraması: PHP ve HTML etiketleri, parça sınırı, baş bölümdeki SVG', function (): void {
    $chunkEdge = $this->fixtures->write('sinir.bin', str_repeat("\x00", 1024 * 1024 - 3).'<?php '.str_repeat("\x00", 10));
    $headSvg = $this->fixtures->write('svg.bin', str_repeat("\x01", 100).'<svg xmlns="x">');
    $lateSvg = $this->fixtures->write('gec.bin', str_repeat("\x01", 8192).'<svg>');
    $binary = $this->fixtures->write('temiz.bin', random_bytes(4096).'<?xml version="1.0"?><x:xmpmeta>');
    $stream = fopen('php://memory', 'r+b');
    fwrite($stream, 'abc<script>alert(1)</script>');

    expect(PolyglotScanner::containsCode($chunkEdge))->toBeTrue()
        ->and(PolyglotScanner::containsCode($headSvg))->toBeTrue()
        ->and(PolyglotScanner::containsCode($lateSvg))->toBeFalse()
        ->and(PolyglotScanner::containsCode($binary))->toBeFalse()
        ->and(PolyglotScanner::containsCode($stream))->toBeTrue()
        ->and(PolyglotScanner::containsCode('/yok/dosya'))->toBeTrue();
})->group('TG-SEC-11');

test('red mesajları Türkçedir', function (): void {
    expect(RejectedUpload::wrongType(MediaType::Audio, MediaType::Image)->getMessage())
        ->toBe('Burada yalnızca Ses dosyası kullanılabilir; yüklenen dosya: Görsel.')
        ->and(RejectedUpload::invalidPdf()->getMessage())->toContain('PDF')
        ->and(RejectedUpload::unreadable()->getMessage())->toBe('Dosya okunamadı.');
});
