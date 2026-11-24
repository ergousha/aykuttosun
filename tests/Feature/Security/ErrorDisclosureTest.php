<?php

declare(strict_types=1);

use App\Providers\SecurityServiceProvider;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

beforeEach(function (): void {
    config(['app.debug' => false]);

    Route::middleware('site')->get('/_test/hata', function (): never {
        throw new RuntimeException('Gizli ayrıntı '.base_path('app/Gizli.php'));
    });

    Route::middleware('site')->get('/_test/sql-hatasi', function (): never {
        DB::select('SELECT * FROM olmayan_tablo_gizli');

        throw new LogicException('erişilmez');
    });
});

function assertNothingLeaks(TestResponse $response): void
{
    $body = (string) $response->getContent();

    foreach (['Gizli', 'olmayan_tablo', 'SQLSTATE', base_path(), '/vendor/', 'Illuminate\\', 'Stack trace', '#0 ', 'PHP '.PHP_VERSION, app()->version(), 'Laravel'] as $secret) {
        expect($body)->not->toContain($secret);
    }

    expect($response->headers->has('X-Powered-By'))->toBeFalse()
        ->and((string) $response->headers->get('Server'))->not->toMatch('/\d/');
}

test('sunucu hatası sayfası yığın izi, dosya yolu, sorgu veya sürüm göstermez', function (string $url): void {
    $response = $this->get($url)->assertStatus(500);

    assertNothingLeaks($response);
})->with(['/_test/hata', '/_test/sql-hatasi'])->group('TG-SEC-18');

test('JSON hata yanıtı yalnızca genel ileti içerir', function (): void {
    $response = $this->getJson('/_test/hata')->assertStatus(500);

    expect($response->json())->toBe(['message' => 'Server Error']);
    assertNothingLeaks($response);
})->group('TG-SEC-18');

test('bulunamayan sayfa ve yetkisiz panel isteği ayrıntı göstermez', function (): void {
    assertNothingLeaks($this->get('/olmayan/sayfa.php')->assertNotFound());
    assertNothingLeaks($this->getJson('/panel/users')->assertUnauthorized());
})->group('TG-SEC-18');

test('üretimde APP_DEBUG=true verilse bile hata ayıklama kapalıdır', function (): void {
    $this->app->detectEnvironment(fn (): string => 'production');
    config(['app.debug' => true]);

    try {
        new SecurityServiceProvider($this->app)->boot($this->app['config']);

        expect(config('app.debug'))->toBeFalse();
    } finally {
        $this->app->detectEnvironment(fn (): string => 'testing');
    }
})->group('TG-SEC-18');
