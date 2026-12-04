<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Http\Controllers\Site\EventController;
use App\Http\Controllers\Site\EventPreviewController;
use App\Http\Controllers\Site\TevhidhaneController;
use App\Http\Controllers\Site\TevhidhaneRegistrationController;
use App\Http\Middleware\AuthenticateMember;
use App\Http\Middleware\EnsureMemberEmailIsVerified;
use App\Http\Middleware\MemberNoCacheHeaders;
use App\Http\Middleware\StrictThrottle;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Support\Facades\Route;

/*
| İki sekmeli Etkinlikler (#65, Epic #41):
|
| 1. Açık Etkinlikler ("site" grubu — oturumsuz, tam sayfa önbellekli, JSON-LD ve sitemap.xml dâhil):
|    - GET /etkinlikler
|    - GET /etkinlik/{slug}
|
| 2. Tevhidhâne ("web" grubu + MemberNoCacheHeaders: Cache-Control: no-store, private + X-Robots-Tag: noindex, nofollow):
|    - GET  /etkinlikler/tevhidhane              (giriş kapısı: misafir → tanıtım+giriş/kayıt; doğrulanmamış → hatırlatma; doğrulanmış → liste)
|    - GET  /etkinlikler/tevhidhane/{slug}       (AuthenticateMember + EnsureMemberEmailIsVerified)
|    - POST /etkinlikler/tevhidhane/{slug}/basvur (AuthenticateMember + EnsureMemberEmailIsVerified + StrictThrottle:katilim + CSRF)
|
| Ziyaretçi kodu Zoom gizli bilgilerine hiç dokunmaz (TG-APP-14, tests/Arch/EventPrivacyTest.php).
*/

$eventSlug = '[a-z0-9]+(?:-[a-z0-9]+)*';

Route::middleware('site')->group(static function () use ($eventSlug): void {
    Route::get('/etkinlikler', [EventController::class, 'index'])->name('site.etkinlikler');
    Route::get('/etkinlik/{slug}', [EventController::class, 'show'])
        ->where('slug', $eventSlug)
        ->name('site.etkinlik');
});

Route::middleware(['web', MemberNoCacheHeaders::class])->group(static function () use ($eventSlug): void {
    Route::get('/etkinlikler/tevhidhane', [TevhidhaneController::class, 'index'])
        ->name('site.etkinlikler.tevhidhane');

    Route::middleware([AuthenticateMember::class, EnsureMemberEmailIsVerified::class])->group(static function () use ($eventSlug): void {
        Route::get('/etkinlikler/tevhidhane/{slug}', [TevhidhaneController::class, 'show'])
            ->where('slug', $eventSlug)
            ->name('site.etkinlikler.tevhidhane.show');

        Route::post('/etkinlikler/tevhidhane/{slug}/basvur', [TevhidhaneRegistrationController::class, 'store'])
            ->where('slug', $eventSlug)
            ->middleware(StrictThrottle::class.':katilim')
            ->name('site.etkinlikler.tevhidhane.basvur');
    });
});

// Önizleme (TG-APP-03, K-C0-04): literal önek; VerifyPreviewSignature türü rotanın "type" varsayılanından okur.
Route::middleware(['web', VerifyPreviewSignature::class])->group(static function (): void {
    Route::get('/onizleme/'.ContentType::Etkinlik->value.'/{id}', EventPreviewController::class)
        ->whereNumber('id')
        ->defaults('type', ContentType::Etkinlik->value)
        ->name('site.onizleme.etkinlik');
});
