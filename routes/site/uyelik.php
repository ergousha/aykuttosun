<?php

declare(strict_types=1);

use App\Http\Controllers\Site\MemberAccountController;
use App\Http\Controllers\Site\MemberEmailVerifyController;
use App\Http\Controllers\Site\MemberMfaChallengeController;
use App\Http\Controllers\Site\MemberMfaRecoveryController;
use App\Http\Controllers\Site\MemberMfaSetupController;
use App\Http\Controllers\Site\MemberPasswordController;
use App\Http\Controllers\Site\MemberPasswordResetController;
use App\Http\Controllers\Site\MemberProfileController;
use App\Http\Controllers\Site\MemberRegistrationController;
use App\Http\Controllers\Site\MemberSessionController;
use App\Http\Controllers\Site\MemberVerificationController;
use App\Http\Middleware\AllowBotChallenge;
use App\Http\Middleware\AuthenticateMember;
use App\Http\Middleware\MemberNoCacheHeaders;
use App\Http\Middleware\RedirectIfMemberAuthenticated;
use App\Http\Middleware\StrictThrottle;
use Illuminate\Support\Facades\Route;

/*
| Site üyelik sistemi, e-posta doğrulama, isteğe bağlı MFA ve hesap yönetimi (#64, Epic #41).
|
| Tüm rotalar "web" grubundadır (oturum, CSRF zorunlu — TG-SEC-07) ve MemberNoCacheHeaders ile
| "Cache-Control: no-store, private" + "X-Robots-Tag: noindex, nofollow" başlıklarını alır.
| Ana site sayfaları ("site" grubu, TG-APP-24) tamamen oturumsuz ve tam sayfa önbellekli kalır.
*/

Route::middleware(['web', MemberNoCacheHeaders::class])->group(static function (): void {
    // Misafir üyelik rotaları (giriş yapmış üye /hesabim'a yönlendirilir).
    Route::middleware(RedirectIfMemberAuthenticated::class)->group(static function (): void {
        Route::get('/kayit', [MemberRegistrationController::class, 'create'])
            ->middleware(AllowBotChallenge::class)
            ->name('site.uyelik.kayit');
        Route::post('/kayit', [MemberRegistrationController::class, 'store'])
            ->middleware(StrictThrottle::class.':member-register')
            ->name('site.uyelik.kayit.gonder');

        Route::get('/giris', [MemberSessionController::class, 'create'])
            ->name('site.uyelik.giris');
        Route::post('/giris', [MemberSessionController::class, 'store'])
            ->middleware(StrictThrottle::class.':member-login')
            ->name('site.uyelik.giris.gonder');

        Route::get('/giris/dogrulama', [MemberMfaChallengeController::class, 'create'])
            ->name('site.uyelik.mfa');
        Route::post('/giris/dogrulama', [MemberMfaChallengeController::class, 'store'])
            ->middleware(StrictThrottle::class.':member-mfa')
            ->name('site.uyelik.mfa.onayla');

        Route::get('/parola-sifirla', [MemberPasswordResetController::class, 'create'])
            ->name('site.uyelik.parola-sifirla');
        Route::post('/parola-sifirla', [MemberPasswordResetController::class, 'store'])
            ->middleware(StrictThrottle::class.':member-password-reset')
            ->name('site.uyelik.parola-sifirla.gonder');
        Route::get('/parola-sifirla/{token}', [MemberPasswordResetController::class, 'edit'])
            ->name('site.uyelik.parola-sifirla.form');
        Route::post('/parola-sifirla/{token}', [MemberPasswordResetController::class, 'update'])
            ->middleware(StrictThrottle::class.':member-password-reset')
            ->name('site.uyelik.parola-sifirla.guncelle');
    });

    // İmzalı e-posta doğrulama bağlantısı (farklı cihazda veya misafir oturumda da çalışır).
    Route::get('/eposta-dogrula/{id}/{hash}', MemberEmailVerifyController::class)
        ->whereNumber('id')
        ->middleware(['signed', StrictThrottle::class.':member-verification'])
        ->name('site.uyelik.dogrula.onayla');

    // Giriş yapmış üye rotaları ("member" auth guard).
    Route::middleware(AuthenticateMember::class)->group(static function (): void {
        Route::get('/eposta-dogrula', [MemberVerificationController::class, 'show'])
            ->name('site.uyelik.dogrula');
        Route::post('/eposta-dogrula/yeniden-gonder', [MemberVerificationController::class, 'store'])
            ->middleware(StrictThrottle::class.':member-verification')
            ->name('site.uyelik.dogrula.yeniden');

        Route::post('/cikis', [MemberSessionController::class, 'destroy'])
            ->name('site.uyelik.cikis');

        Route::get('/hesabim', [MemberAccountController::class, 'show'])
            ->name('site.uyelik.hesabim');
        Route::post('/hesabim/profil', [MemberProfileController::class, 'update'])
            ->name('site.uyelik.hesabim.profil');
        Route::post('/hesabim/parola', [MemberPasswordController::class, 'update'])
            ->name('site.uyelik.hesabim.parola');
        Route::post('/hesabim/mfa/baslat', [MemberMfaSetupController::class, 'store'])
            ->name('site.uyelik.hesabim.mfa.baslat');
        Route::post('/hesabim/mfa/etkinlestir', [MemberMfaSetupController::class, 'update'])
            ->name('site.uyelik.hesabim.mfa.etkinlestir');
        Route::post('/hesabim/mfa/kurtarma-kodlari', [MemberMfaRecoveryController::class, 'store'])
            ->name('site.uyelik.hesabim.mfa.kurtarma');
        Route::post('/hesabim/mfa/kapat', [MemberMfaSetupController::class, 'destroy'])
            ->name('site.uyelik.hesabim.mfa.kapat');
        Route::post('/hesabim/sil', [MemberAccountController::class, 'destroy'])
            ->name('site.uyelik.hesabim.sil');
    });
});
