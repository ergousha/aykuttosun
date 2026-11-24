<?php

declare(strict_types=1);

use App\Http\Controllers\Site\SayingPreviewController;
use App\Http\Controllers\Site\SayingsController;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Support\Facades\Route;

// Sözler (C4, İG §4.4/§7): tüm sözler, istemci tarafında anlık arama ve "Rastgele" (TG-APP-22).
Route::middleware('site')->group(static function (): void {
    Route::get('/sozler', SayingsController::class)->name('site.sozler');
});

// Söz önizlemesi (TG-APP-03): sözler sayfasındaki kart ve ana sayfanın "Günün Sözü" kartı bu kayıtla.
Route::middleware(['web', VerifyPreviewSignature::class])->group(static function (): void {
    Route::get('/onizleme/soz/{id}', SayingPreviewController::class)
        ->whereNumber('id')
        ->defaults('type', 'soz')
        ->name('onizleme.soz');
});
