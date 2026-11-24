<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Ana sayfa. Şimdilik site kabuğunun (Dalga B3) karşılama sayfası; günlük hikmet ve vitrin Dalga C1'de eklenir.
Route::middleware('site')->group(static function (): void {
    Route::view('/', 'site.kabuk.home')->name('home');
});
