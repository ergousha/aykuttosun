<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Press\PressMedium;
use App\Http\Controllers\Site\PressPublicationController;
use App\Http\Controllers\Site\PressPublicationPreviewController;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Support\Facades\Route;

// Basında Yayımlananlar (#127): dergi ve gazetelerde yayımlanan çalışmalar.
// Statik sekme yolları (/basinda/dergiler, /basinda/gazeteler) {slug} detay rotasından önce tanımlıdır.
Route::middleware('site')->group(static function (): void {
    Route::get(PressMedium::ALL_PATH, [PressPublicationController::class, 'index'])
        ->name(PressMedium::ALL_ROUTE);
    Route::get(PressMedium::Magazine->listPath(), [PressPublicationController::class, 'index'])
        ->defaults('medium', PressMedium::Magazine->value)
        ->name(PressMedium::Magazine->routeName());
    Route::get(PressMedium::Newspaper->listPath(), [PressPublicationController::class, 'index'])
        ->defaults('medium', PressMedium::Newspaper->value)
        ->name(PressMedium::Newspaper->routeName());
    Route::get(PressMedium::ALL_PATH.'/{slug}', [PressPublicationController::class, 'show'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name('site.basinda.show');
});

// Önizleme (TG-APP-03, K-A2-03): imzalı ve süreli; taslak/zamanlanmış da açılır, önbelleğe girmez.
Route::middleware(['web', VerifyPreviewSignature::class])->group(static function (): void {
    Route::get('/onizleme/basinda/{id}', PressPublicationPreviewController::class)
        ->defaults('type', ContentType::Basinda->value)
        ->whereNumber('id')
        ->name('site.onizleme.basinda');
});
