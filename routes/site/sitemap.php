<?php

declare(strict_types=1);

use App\Http\Controllers\Site\RobotsController;
use App\Http\Controllers\Site\SitemapController;
use Illuminate\Support\Facades\Route;

/*
| Arama motorları için site haritası ve robots.txt (Dalga C entegrasyonu, docs/kararlar.md K-CE-08).
*/

Route::middleware('site')->group(static function (): void {
    Route::get('/sitemap.xml', SitemapController::class)->name('site.sitemap');
    Route::get('/robots.txt', RobotsController::class)->name('site.robots');
});
