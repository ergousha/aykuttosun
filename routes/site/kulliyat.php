<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Http\Controllers\Site\KulliyatController;
use App\Http\Controllers\Site\KulliyatPreviewController;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Support\Facades\Route;

// Külliyat (Dalga C5, İG §4.5, §7): eski adresler /kitaplar ve /risale/{ad} (plan §4.12); sondaki eğik çizgi
// RedirectTrailingSlash ile 301. Görünmeyen eser 404.
Route::middleware('site')->group(static function (): void {
    Route::get('/kitaplar', [KulliyatController::class, 'index'])->name('site.kitaplar');
    Route::get('/risale/{slug}', [KulliyatController::class, 'show'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('site.risale');
});

// Önizleme (TG-APP-03, K-A2-03, K-B3-13): literal önekli adres; VerifyPreviewSignature türü rota varsayılanından okur.
Route::middleware(['web', VerifyPreviewSignature::class])->group(static function (): void {
    Route::get('/onizleme/eser/{id}', [KulliyatPreviewController::class, 'book'])
        ->whereNumber('id')
        ->defaults('type', ContentType::Eser->value)
        ->name('site.onizleme.eser');
    Route::get('/onizleme/kulliyat-serisi/{id}', [KulliyatPreviewController::class, 'series'])
        ->whereNumber('id')
        ->defaults('type', ContentType::KulliyatSerisi->value)
        ->name('site.onizleme.kulliyat-serisi');
});
