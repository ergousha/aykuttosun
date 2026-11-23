<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

// Geçici ana sayfa: site kabuğu (Dalga B3) gelene kadar yer tutucu.
Route::view('/', 'site.placeholder')->name('home');
