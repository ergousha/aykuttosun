<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Http\Controllers\Site\EventController;
use App\Http\Controllers\Site\EventPreviewController;
use App\Http\Controllers\Site\EventRegistrationController;
use App\Http\Controllers\Site\EventRegistrationReceivedController;
use App\Http\Middleware\AllowBotChallenge;
use App\Http\Middleware\StrictThrottle;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Support\Facades\Route;

/*
| Etkinlikler ve katılım talebi (Dalga D1, İG §4.7.1–4.7.2; docs/kararlar.md K-D1-01..04).
|
| - /etkinlikler ve /etkinlik/{slug}: "site" grubu (oturum, çerez, CSRF yok; tam sayfa önbelleği, TG-APP-24).
|   Eski adres /etkinlikler korunur (plan §4.12; sondaki eğik çizgi RedirectTrailingSlash ile 301).
| - Katılım formu ayrı adreste ve "web" grubunda (CSRF, TG-SEC-07): önbelleklenen etkinlik sayfası CSRF belirteci
|   taşımaz. Gönderim "katilim" sınırıyla IP başına dakikada 5 (TG-SEC-10, K-B1-10: önbellekli GET'te değil POST'ta);
|   StrictThrottle önce sayar sonra denetler, eşzamanlı isteklerde de sınır tutar (K-DD-01).
| - Ziyaretçi kodu Zoom bilgilerine dokunmaz (TG-APP-14, tests/Arch/EventPrivacyTest.php).
*/

$eventSlug = '[a-z0-9]+(?:-[a-z0-9]+)*';

Route::middleware('site')->group(static function () use ($eventSlug): void {
    Route::get('/etkinlikler', [EventController::class, 'index'])->name('site.etkinlikler');
    Route::get('/etkinlik/{slug}', [EventController::class, 'show'])
        ->where('slug', $eventSlug)
        ->name('site.etkinlik');
});

Route::middleware('web')->group(static function () use ($eventSlug): void {
    Route::get('/etkinlik/{slug}/katilim', [EventRegistrationController::class, 'create'])
        ->where('slug', $eventSlug)
        ->middleware(AllowBotChallenge::class)
        ->name('site.etkinlik.katilim');
    Route::post('/etkinlik/{slug}/katilim', [EventRegistrationController::class, 'store'])
        ->where('slug', $eventSlug)
        ->middleware(StrictThrottle::class.':katilim')
        ->name('site.etkinlik.katilim.gonder');
    Route::get('/etkinlik/{slug}/katilim/alindi', EventRegistrationReceivedController::class)
        ->where('slug', $eventSlug)
        ->name('site.etkinlik.katilim.alindi');
});

// Önizleme (TG-APP-03, K-C0-04): literal önek; VerifyPreviewSignature türü rotanın "type" varsayılanından okur.
Route::middleware(['web', VerifyPreviewSignature::class])->group(static function (): void {
    Route::get('/onizleme/'.ContentType::Etkinlik->value.'/{id}', EventPreviewController::class)
        ->whereNumber('id')
        ->defaults('type', ContentType::Etkinlik->value)
        ->name('site.onizleme.etkinlik');
});
