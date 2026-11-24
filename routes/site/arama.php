<?php

declare(strict_types=1);

use App\Http\Controllers\Site\SearchController;
use Illuminate\Support\Facades\Route;

/*
| Site geneli arama (Dalga C entegrasyonu, TG-APP-22, docs/kararlar.md K-CE-05).
*/

Route::middleware('site')->group(static function (): void {
    Route::get('/arama', SearchController::class)->middleware('throttle:arama')->name('site.arama');
});
