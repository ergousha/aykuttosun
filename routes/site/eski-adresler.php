<?php

declare(strict_types=1);

use App\Http\Controllers\Site\LegacyIndexFileController;
use App\Http\Controllers\Site\LegacyLogoController;
use Illuminate\Support\Facades\Route;

// Eski sitenin içerik dışı adresleri (Dalga D4, plan §4.12; eşleme docs/eski-adresler.md). İçerik sayfalarının eski
// adresleri modüllerin kendi rotalarıdır; sondaki eğik çizgi RedirectTrailingSlash ile 301.
Route::middleware('site')->group(static function (): void {
    Route::get('/logo/{format}/{file}', LegacyLogoController::class)
        ->where(['format' => 'png|svg', 'file' => '[a-z0-9-]+\.(?:png|svg)'])
        ->name('site.eski-logo');

    // Eski sayfa dosyalarının kendi yolları: /index.html → /, /makale/{slug}/index.html → /makale/{slug} (tek 301,
    // K-DD-06). Yol parçaları eski dosya adlarının karakterleriyle sınırlıdır; "//" ile başlayan dış adres oluşmaz.
    Route::get('/{yol}', LegacyIndexFileController::class)
        ->where('yol', '(?:[a-z0-9-]+/)*index\.html')
        ->name('site.eski-index');
});
