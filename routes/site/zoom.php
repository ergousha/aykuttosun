<?php

declare(strict_types=1);

use App\Http\Controllers\Zoom\ZoomRoomController;
use App\Http\Controllers\Zoom\ZoomWebhookController;
use App\Http\Middleware\AllowZoomEmbed;
use App\Http\Middleware\AuthenticateMember;
use App\Http\Middleware\EnsureMemberEmailIsVerified;
use App\Http\Middleware\MemberNoCacheHeaders;
use App\Http\Middleware\StrictThrottle;
use App\Http\Middleware\VerifyZoomSignature;
use Illuminate\Support\Facades\Route;

/*
| Site içi gömülü Zoom odası (#66) ve Zoom Webhook (#67, Epic #41):
|
| - GET  /etkinlikler/tevhidhane/{slug}/katil        : web + auth:member + verified + no-store/noindex + AllowZoomEmbed.
|   Giriş hakkını ASLA GET isteğinde tüketmez.
| - POST /etkinlikler/tevhidhane/{slug}/katil/oturum : web + auth:member + verified + no-store/noindex + StrictThrottle + CSRF.
|   Atomik tek giriş kilidi, JIT Zoom Registrant ve HS256 Meeting SDK JWT döner.
| - POST /zoom/webhook                               : oturumsuz site grubu (CSRF istisna listesi BOŞ — K-B1-11) +
|   StrictThrottle + VerifyZoomSignature (x-zm-signature HMAC-SHA256 + CRC url_validation).
*/

$eventSlug = '[a-z0-9]+(?:-[a-z0-9]+)*';

Route::middleware([
    'site',
    StrictThrottle::class.':zoom-webhook',
    VerifyZoomSignature::class,
])->post('/zoom/webhook', ZoomWebhookController::class)
    ->name('zoom.webhook');

Route::middleware([
    'web',
    MemberNoCacheHeaders::class,
    AuthenticateMember::class,
    EnsureMemberEmailIsVerified::class,
])->group(static function () use ($eventSlug): void {
    Route::get('/etkinlikler/tevhidhane/{slug}/katil', [ZoomRoomController::class, 'show'])
        ->where('slug', $eventSlug)
        ->middleware(AllowZoomEmbed::class)
        ->name('site.etkinlikler.tevhidhane.katil');

    Route::post('/etkinlikler/tevhidhane/{slug}/katil/oturum', [ZoomRoomController::class, 'store'])
        ->where('slug', $eventSlug)
        ->middleware(StrictThrottle::class.':zoom-session')
        ->name('site.etkinlikler.tevhidhane.katil.oturum');
});
