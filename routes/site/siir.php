<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Http\Controllers\Site\PoemController;
use App\Http\Controllers\Site\PoemPreviewController;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Support\Facades\Route;

// Şiirler (Dalga C3, İG §4.3): eski adresler /siirler ve /siir/{slug} (plan §4.12; sondaki eğik çizgi 301,
// RedirectTrailingSlash). Önbelleklenebilir ziyaretçi sayfaları "site" grubundadır.
Route::middleware('site')->group(static function (): void {
    Route::get('/siirler', [PoemController::class, 'index'])->name('site.siirler');
    Route::get('/siir/{slug}', [PoemController::class, 'show'])
        ->where('slug', '[A-Za-z0-9-]+')
        ->name('site.siir');
});

// Önizleme (TG-APP-03, K-A2-03, K-C0-04): imzalı, süreli; taslak ve zamanlanmış da açılır. "web" grubunda
// (önbelleğe girmez). VerifyPreviewSignature {type} parametresini okur; literal önekte varsayılan değerdir.
Route::middleware(['web', VerifyPreviewSignature::class])->group(static function (): void {
    Route::get('/onizleme/siir/{id}', PoemPreviewController::class)
        ->whereNumber('id')
        ->defaults('type', ContentType::Siir->value)
        ->name('site.siir.onizleme');
});
