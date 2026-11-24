<?php

declare(strict_types=1);

use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Session\TokenMismatchException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

beforeEach(function (): void {
    config(['app.debug' => false]);

    Route::middleware('site')->group(function (): void {
        Route::get('/_hata/500', fn (): never => throw new RuntimeException('Gizli ayrıntı /var/www/html/app/Gizli.php SQLSTATE'));
        Route::get('/_hata/403', fn () => abort(403, 'This action is unauthorized.'));
        Route::get('/_hata/419', fn (): never => throw new TokenMismatchException('CSRF token mismatch.'));
        Route::get('/_hata/429', fn (): never => throw new ThrottleRequestsException('Too Many Attempts.'));
        Route::get('/_hata/503', fn () => abort(503));
        Route::get('/_hata/405', fn () => abort(405));
    });
});

test('hata sayfaları Türkçe, sitenin görünümüyle ve ayrıntı sızdırmadan çizilir', function (string $path, int $status, string $title): void {
    $response = $this->get($path)->assertStatus($status);
    $html = (string) $response->getContent();

    expect($html)
        ->toContain('<html lang="tr">')
        ->toContain('<header class="topbar"')
        ->toContain('<footer class="footer"')
        ->toContain('<h1>'.$title.'</h1>')
        ->toContain('<meta name="robots" content="noindex,follow">')
        ->toContain('data-test="error-home"')
        ->not->toContain('Gizli ayrıntı')
        ->not->toContain('/var/www')
        ->not->toContain('SQLSTATE')
        ->not->toContain('This action is unauthorized')
        ->not->toContain('Stack trace')
        ->not->toContain('Laravel')
        ->not->toContain('PHP '.PHP_MAJOR_VERSION)
        ->not->toContain('Symfony');
})->with([
    '404' => ['/hic-olmayan-bir-sayfa', 404, 'Sayfa bulunamadı'],
    '403' => ['/_hata/403', 403, 'Erişim izni yok'],
    '419' => ['/_hata/419', 419, 'Sayfanın süresi doldu'],
    '429' => ['/_hata/429', 429, 'Çok fazla istek'],
    '500' => ['/_hata/500', 500, 'Bir sorun oluştu'],
    '503' => ['/_hata/503', 503, 'Kısa bir bakım çalışması'],
    '405 (genel 4xx)' => ['/_hata/405', 405, 'İstek yerine getirilemedi'],
])->group('TG-SEC-18');

test('genel 4xx sayfası gerçek durum kodunu gösterir', function (): void {
    $this->get('/_hata/405')->assertStatus(405)->assertSee('data-test="error-code">405</p>', false);
})->group('TG-SEC-18');

test('5xx hata sayfaları veritabanına dokunmaz', function (string $path): void {
    $queries = 0;
    DB::listen(function () use (&$queries): void {
        $queries++;
    });

    $this->get($path);

    expect($queries)->toBe(0);
})->with(['/_hata/500', '/_hata/503'])->group('TG-SEC-18');

test('bakım modunda (deploy) 503 sayfası gösterilir', function (): void {
    $this->app->maintenanceMode()->activate([]);

    try {
        $this->get('/')
            ->assertStatus(503)
            ->assertSee('Kısa bir bakım çalışması')
            ->assertSee('Site şu anda güncelleniyor.');
    } finally {
        $this->app->maintenanceMode()->deactivate();
    }
})->group('TG-SEC-18');
