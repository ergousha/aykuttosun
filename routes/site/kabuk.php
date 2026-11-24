<?php

declare(strict_types=1);

use App\Http\Controllers\Site\ManifestController;
use App\Http\Controllers\Site\ServiceWorkerController;
use Illuminate\Support\Facades\Route;

// Site kabuğu (Dalga B3): PWA manifest'i, service worker ve çevrimdışı yedek sayfası (TG-APP-23).
Route::middleware('site')->group(static function (): void {
    Route::get('/manifest.webmanifest', ManifestController::class)->name('site.manifest');
    Route::get('/sw.js', ServiceWorkerController::class)->name('site.service-worker');
    Route::view('/cevrimdisi', 'site.kabuk.offline')->name('site.offline');
});
