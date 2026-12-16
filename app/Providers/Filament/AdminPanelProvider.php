<?php

declare(strict_types=1);

namespace App\Providers\Filament;

use App\Filament\Auth\Login;
use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Auth\ResetPassword;
use App\Filament\NavigationGroup;
use App\Filament\Support\InitialsAvatarProvider;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Http\Middleware\Authenticate;
use Filament\Http\Middleware\AuthenticateSession;
use Filament\Http\Middleware\DisableBladeIconComponents;
use Filament\Http\Middleware\DispatchServingFilamentEvent;
use Filament\Panel;
use Filament\PanelProvider;
use Filament\Support\Colors\Color;
use Filament\View\PanelsRenderHook;
use Filament\Widgets\AccountWidget;
use Illuminate\Cookie\Middleware\AddQueuedCookiesToResponse;
use Illuminate\Cookie\Middleware\EncryptCookies;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Foundation\Vite;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Session\Middleware\StartSession;
use Illuminate\View\Middleware\ShareErrorsFromSession;

/**
 * Yönetim paneli: /panel (docs/uygulama-plani.md §4.8). Arayüz dili uygulama dilinden (tr) gelir; tarih
 * alanlarının gösterim saat dilimi AppServiceProvider'da (FilamentTimezone) Europe/Istanbul'dur.
 */
class AdminPanelProvider extends PanelProvider
{
    public function panel(Panel $panel): Panel
    {
        return $panel
            ->default()
            ->id('panel')
            ->path('panel')
            // Kimlik (Dalga B1, docs/kararlar.md K-B1-…): kademeli giriş koruması, parola sıfırlama, profil
            // (ad, parola, iki adımlı doğrulama) ve TOTP + kurtarma kodları (TG-SEC-02/03/05).
            ->login(Login::class)
            ->passwordReset(RequestPasswordReset::class, ResetPassword::class)
            ->profile(isSimple: false)
            ->multiFactorAuthentication([
                AppAuthentication::make()->recoverable(),
            ])
            // Avatar yerelde üretilir; ui-avatars.com'a istek gitmez (CSP img-src, K-B1-09).
            ->defaultAvatarProvider(InitialsAvatarProvider::class)
            // Policy'si olmayan kaynak veya eksik policy metodu hata verir (TG-APP-01).
            ->strictAuthorization()
            // Kuyruktaki uzun işlerin sonucu (ör. PDF'ten taslak, K-C0-09). Yoklama kapalı: açık sekme oturumu canlı
            // tutmasın (K-B1-05); bildirimler sayfa açılışında/gezinmede görünür. Tembel yükleme kapalı: sayfa açılırken
            // ayrı bir eşzamanlı Livewire isteği açılmasın (K-D3-06).
            ->databaseNotifications(isLazy: false)
            ->databaseNotificationsPolling(null)
            ->brandName('Aykut Tosun')
            ->favicon('/icons/favicon-panel-32.png')
            ->colors([
                'primary' => Color::Amber,
            ])
            ->renderHook(
                PanelsRenderHook::HEAD_END,
                static fn (): string => app(Vite::class)(['resources/css/panel-editor.css'])->toHtml(),
            )
            // Menü grupları ve sırası: docs/uygulama-plani.md §6.
            ->navigationGroups(NavigationGroup::class)
            ->discoverResources(in: app_path('Filament/Resources'), for: 'App\Filament\Resources')
            // "Özet" ekranı App\Filament\Pages\Dashboard'dur (keşifle kaydolur).
            ->discoverPages(in: app_path('Filament/Pages'), for: 'App\Filament\Pages')
            ->discoverWidgets(in: app_path('Filament/Widgets'), for: 'App\Filament\Widgets')
            ->widgets([
                AccountWidget::class,
            ])
            ->middleware([
                EncryptCookies::class,
                AddQueuedCookiesToResponse::class,
                StartSession::class,
                AuthenticateSession::class,
                ShareErrorsFromSession::class,
                PreventRequestForgery::class,
                SubstituteBindings::class,
                DisableBladeIconComponents::class,
                DispatchServingFilamentEvent::class,
            ])
            ->authMiddleware([
                Authenticate::class,
            ]);
    }
}
