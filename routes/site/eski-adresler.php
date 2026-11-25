<?php

declare(strict_types=1);

use App\Http\Controllers\Site\LegacyLogoController;
use Illuminate\Support\Facades\Route;

// Eski sitenin içerik dışı adresleri (Dalga D4, plan §4.12; eşleme docs/eski-adresler.md). İçerik sayfalarının eski
// adresleri modüllerin kendi rotalarıdır; sondaki eğik çizgi RedirectTrailingSlash ile 301.
Route::middleware('site')->group(static function (): void {
    Route::get('/logo/{format}/{file}', LegacyLogoController::class)
        ->where(['format' => 'png|svg', 'file' => '[a-z0-9-]+\.(?:png|svg)'])
        ->name('site.eski-logo');
});
