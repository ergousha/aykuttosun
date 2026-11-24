<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Http\Controllers\Site\ListenController;
use Illuminate\Support\Facades\Route;

// Sesli dinleme sayacı (plan §4.7, K-C0-03). Yanıt 204 + no-store olduğu için tam sayfa önbelleğine hiç girmez;
// bu yüzden throttle burada etkilidir (K-B1-10). Service worker /i/ önekini önbelleğe almaz (K-B3-10).
Route::middleware(['site', 'throttle:dinle'])->group(static function (): void {
    Route::get('/i/dinle/{tur}/{id}', ListenController::class)
        ->where('tur', ContentType::listenablePattern())
        ->whereNumber('id')
        ->name('site.dinle');
});
