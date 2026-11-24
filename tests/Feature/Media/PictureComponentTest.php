<?php

declare(strict_types=1);

use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Models\User;
use App\Support\Media\MediaUploader;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Media\CreatesMedia;
use Tests\Support\Media\MediaFixtures;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Storage::fake('local');
    config(['media.image.max_width' => 400, 'media.image.widths' => [100, 200]]);
});

test('<picture>: WebP srcset, sizes, ölçüler, tembel yükleme ve alternatif metin', function (): void {
    $this->actingAs(User::factory()->editor()->create());
    $fixtures = new MediaFixtures;
    $media = app(MediaUploader::class)->upload($fixtures->jpeg(800, 400), 'kapak.jpg', ['alt' => 'Ney & "kamış"']);
    $fixtures->cleanup();

    $html = (string) $this->blade(
        '<x-media.picture :media="$media" sizes="(min-width: 768px) 720px, 100vw" class="cover" data-test="kapak" />',
        ['media' => $media],
    );

    expect($html)
        ->toContain('<source type="image/webp" srcset="'.e($media->webpSrcset()).'" sizes="(min-width: 768px) 720px, 100vw">')
        ->toContain('100w')->toContain('200w')->toContain('400w')
        ->toContain('src="/media/'.$media->path.'"')
        ->toContain('alt="Ney &amp; &quot;kamış&quot;"')
        ->toContain('width="400"')->toContain('height="200"')
        ->toContain('loading="lazy"')->toContain('decoding="async"')
        ->toContain('class="cover"')->toContain('data-test="kapak"')
        ->not->toContain('fetchpriority');
})->group('TG-APP-19');

test('öncelikli görsel hemen yüklenir; alt metin verilebilir', function (): void {
    $media = CreatesMedia::make(attributes: ['alt' => 'Kayıtlı']);

    $html = (string) $this->blade('<x-media.picture :media="$media" :priority="true" alt="Aykut Tosun" />', ['media' => $media]);

    expect($html)->toContain('loading="eager"')
        ->toContain('fetchpriority="high"')
        ->toContain('alt="Aykut Tosun"')
        ->not->toContain('<source');
})->group('TG-APP-19');

test('medya yoksa, görsel değilse veya işlenmediyse hiçbir şey üretilmez', function (?string $case): void {
    $media = match ($case) {
        'pending' => CreatesMedia::make(status: MediaStatus::Pending),
        'failed' => CreatesMedia::make(status: MediaStatus::Failed),
        'audio' => CreatesMedia::make(MediaType::Audio),
        default => null,
    };

    expect(trim((string) $this->blade('<x-media.picture :media="$media" />', ['media' => $media])))->toBe('');
})->with([null, 'pending', 'failed', 'audio'])->group('TG-APP-19');
