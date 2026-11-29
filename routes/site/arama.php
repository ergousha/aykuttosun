<?php

declare(strict_types=1);

use App\Http\Controllers\Site\SearchController;
use App\Http\Middleware\StrictThrottle;
use Illuminate\Support\Facades\Route;

/*
| Site geneli arama (Dalga C entegrasyonu, TG-APP-22, docs/kararlar.md K-CE-05). Hız sınırı "arama" StrictThrottle ile
| (önce sayar, sonra denetler; TG-SEC-10, K-DD-01).
*/

Route::middleware('site')->group(static function (): void {
    Route::get('/arama', SearchController::class)->middleware(StrictThrottle::class.':arama')->name('site.arama');
});
