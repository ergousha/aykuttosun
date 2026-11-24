<?php

declare(strict_types=1);

use App\Http\Controllers\Site\WritingController;
use App\Http\Controllers\Site\WritingHubController;
use App\Http\Controllers\Site\WritingPreviewController;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Support\Facades\Route;

// Yazılar (C2): makaleler ve denemeler. Eski adresler aynen korunur (plan §4.12); sondaki eğik çizgi 301
// (RedirectTrailingSlash). Slug yalnızca TurkishSlugger çıktısı biçimindedir; başka adres 404.
Route::middleware('site')->group(static function (): void {
    Route::get('/yazilar', WritingHubController::class)->name('site.yazilar');

    foreach (['makale' => 'makaleler', 'deneme' => 'denemeler'] as $type => $list) {
        Route::get('/'.$list, [WritingController::class, 'index'])->defaults('tur', $type)->name('site.'.$list);
        Route::get('/'.$type.'/{slug}', [WritingController::class, 'show'])
            ->defaults('tur', $type)
            ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
            ->name('site.'.$type);
    }
});

// Önizleme (TG-APP-03, K-A2-03, K-B3-13): imzalı ve süreli; taslak/zamanlanmış da açılır, önbelleğe girmez.
Route::middleware(['web', VerifyPreviewSignature::class])->group(static function (): void {
    Route::get('/onizleme/makale/{id}', WritingPreviewController::class)->defaults('type', 'makale')->whereNumber('id')->name('site.onizleme.makale');
    Route::get('/onizleme/deneme/{id}', WritingPreviewController::class)->defaults('type', 'deneme')->whereNumber('id')->name('site.onizleme.deneme');
});
