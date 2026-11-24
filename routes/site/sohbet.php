<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Http\Controllers\Site\PodcastController;
use App\Http\Controllers\Site\TalkSeriesController;
use App\Http\Controllers\Site\TalkSeriesPreviewController;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Support\Facades\Route;

// Sohbet serileri ve podcastler (Dalga C6, İG 4.6). Eski adresler aynen korunur (plan §4.12); sondaki eğik
// çizgili biçimler RedirectTrailingSlash ile 301 alır.
Route::middleware('site')->group(static function (): void {
    Route::get('/sohbetler', [TalkSeriesController::class, 'index'])->name('site.sohbetler');
    Route::get('/sohbet/{slug}', [TalkSeriesController::class, 'show'])
        ->where('slug', '[A-Za-z0-9-]+')
        ->name('site.sohbet');
    Route::get('/podcastler', PodcastController::class)->name('site.podcastler');
});

// Önizleme (TG-APP-03, K-C0-04): literal önek; VerifyPreviewSignature türü rotanın "type" varsayılanından okur.
Route::middleware(['web', VerifyPreviewSignature::class])->group(static function (): void {
    Route::get('/onizleme/sohbet/{id}', TalkSeriesPreviewController::class)
        ->whereNumber('id')
        ->defaults('type', ContentType::Sohbet->value)
        ->name('site.onizleme.sohbet');
});
