<?php

declare(strict_types=1);

use App\Http\Controllers\Site\SayingLikeController;
use App\Http\Middleware\StrictThrottle;
use Illuminate\Support\Facades\Route;

// Söz beğeni sayacı (docs/kararlar.md K-ED-11). Oturumsuz site grubundadır (CSRF istisnası gerekmez);
// 204 + no-store yanıtı tam sayfa önbelleğine ve service worker'a (/i/ öneki hariç) girmez.
Route::middleware(['site', StrictThrottle::class.':begeni'])->group(static function (): void {
    Route::post('/i/begen/soz/{id}', SayingLikeController::class)
        ->whereNumber('id')
        ->name('site.begen');
});
