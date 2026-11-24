<?php

declare(strict_types=1);

use App\Http\Controllers\Site\HomeController;
use Illuminate\Support\Facades\Route;

// Ana sayfa (C1): karşılama vitrini, günün âyeti/hadisi/sözü, okuma köşesi ve diğer modüllerin kartları.
// Tam sayfa önbelleğindedir; içerik İstanbul gece yarısında değişir (PageCache::bumpAt, docs/kararlar.md K-C1-05).
Route::middleware('site')->group(static function (): void {
    Route::get('/', HomeController::class)->name('home');
});
