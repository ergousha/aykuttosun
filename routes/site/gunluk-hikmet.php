<?php

declare(strict_types=1);

use App\Http\Controllers\Site\WisdomPreviewController;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Support\Facades\Route;

// Günlük hikmet önizlemesi (C1, TG-APP-03, K-C0-04): ana sayfanın âyet/hadis kartı bu kayıtla. Literal önekli
// adres; VerifyPreviewSignature {type} parametresini rotanın varsayılanından okur.
Route::middleware(['web', VerifyPreviewSignature::class])->group(static function (): void {
    Route::get('/onizleme/ayet/{id}', WisdomPreviewController::class)
        ->whereNumber('id')
        ->defaults('type', 'ayet')
        ->name('onizleme.ayet');
    Route::get('/onizleme/hadis/{id}', WisdomPreviewController::class)
        ->whereNumber('id')
        ->defaults('type', 'hadis')
        ->name('onizleme.hadis');
});
