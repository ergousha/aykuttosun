<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Geçici ana sayfa: site kabuğu (Dalga B3) gelene kadar yer tutucu.
Route::middleware('site')->group(static function (): void {
    Route::view('/', 'site.placeholder')->name('home');
});
