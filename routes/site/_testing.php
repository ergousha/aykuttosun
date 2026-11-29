<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;
use Tests\Senaryo\Http\ClockController;
use Tests\Senaryo\Http\SeedController;

/*
| Senaryo testlerinin (Cypress) uç noktaları — TG-TST-05. YALNIZCA APP_ENV=testing iken kaydedilir; diğer
| ortamlarda rota yoktur ve istek 404 döner (tests/Feature/Senaryo/TestingEndpointsTest.php).
|
|   POST /_test/seed/{senaryo}  veritabanını sıfırlar ve Tests\Senaryo\Seeders\<Senaryo>Seeder'ı çalıştırır
|   POST /_test/saat            uygulama saatini dondurur / ileri alır / sıfırlar (sonraki isteklerde geçerli)
|
| Denetleyiciler ve tohumlar tests/Senaryo altındadır (autoload-dev): üretim paketine girmezler.
| CSRF: "site" grubundadırlar (oturum ve CSRF yok); Cypress bunları cy.request ile çağırır. Üretimde
| var olmadıkları için TG-SEC-07 istisnası sayılmazlar (docs/kararlar.md K-B4-06).
*/

if (! app()->environment('testing')) {
    return;
}

Route::middleware('site')->prefix('_test')->group(static function (): void {
    Route::post('seed/{scenario}', SeedController::class)
        ->where('scenario', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('testing.seed');

    Route::post('saat', ClockController::class)->name('testing.clock');
});
