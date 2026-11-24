<?php

declare(strict_types=1);

use App\Domain\Publishing\PreviewUrl;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Support\Facades\Route;

// Modül türleri (makale, deneme …) kendi önizleme rotalarını kaydeder; bu testler hiçbir modülün sahiplenmediği
// bir tür kullanır.
beforeEach(function (): void {
    Route::middleware(['web', VerifyPreviewSignature::class])
        ->get(PreviewUrl::PATH_PREFIX.'/{type}/{id}', fn (string $type, string $id): ResponseFactory|\Illuminate\Http\Response => response("<p>{$type} {$id}</p>"));
});

test('imzalı önizleme adresi açılır, önbelleğe ve arama motorlarına kapalıdır', function (): void {
    $url = app(PreviewUrl::class)->generate('test-turu', 5);

    expect($url)->toStartWith(config('app.url').'/onizleme/test-turu/5?expires=');

    $this->get($url)
        ->assertOk()
        ->assertSee('test-turu 5')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('Cache-Control', 'no-store, private');
})->group('TG-APP-03');

test('süresi dolan veya değiştirilen önizleme adresi 403 döner', function (): void {
    $url = app(PreviewUrl::class)->generate('test-turu', 5);

    $this->get(str_replace('/5?', '/6?', $url))->assertForbidden();
    $this->get('/onizleme/test-turu/5')->assertForbidden();

    $this->travel(61)->minutes();

    $this->get($url)->assertForbidden();
})->group('TG-APP-03');

test('APP_KEY yoksa önizleme servisi kurulmaz', function (): void {
    config(['app.key' => '']);
    app()->forgetInstance(PreviewUrl::class);

    expect(fn () => app(PreviewUrl::class))->toThrow(RuntimeException::class);
})->group('TG-APP-03');
