<?php

use App\Foundation\Application;
use App\Http\Middleware\ApplyTestingState;
use App\Http\Middleware\CachePublicPage;
use App\Http\Middleware\CountPageView;
use App\Http\Middleware\ForceHttps;
use App\Http\Middleware\RedirectTrailingSlash;
use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Routing\Middleware\SubstituteBindings;
use Illuminate\Support\Facades\Route;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        commands: __DIR__.'/../routes/console.php',
        // routes/web.php grup UYGULAMAZ: her routes/site/*.php dosyası rotalarını açıkça "site" (önbelleklenebilir,
        // oturumsuz) veya "web" (oturum, CSRF; formlar) grubuna koyar (docs/uygulama-plani.md §4.5).
        then: static function (): void {
            Route::group([], __DIR__.'/../routes/web.php');
        },
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Her yanıt (site, web, panel, hata sayfaları): HTTPS yönlendirmesi ve güvenlik başlıkları (TG-SEC-09).
        // Global ve en dışta oldukları için "site" grubundaki CachePublicPage'in önünde çalışırlar; önbellekten
        // sunulan (HIT) yanıtlar da başlıkları alır (docs/kararlar.md K-B1-08).
        // ApplyTestingState yalnızca APP_ENV=testing'de senaryo testlerinin saatini uygular (TG-TST-05); diğer
        // ortamlarda etkisizdir.
        $middleware->prepend([ForceHttps::class, SecurityHeaders::class, ApplyTestingState::class]);

        // Host başlığı yalnızca APP_URL'nin alan adı ve alt alan adları olabilir; diğerleri 400 (TG-SEC-03, K-BD-03).
        // Laravel bu denetimi local ve testing ortamlarında atlar.
        $middleware->trustHosts();

        // CSRF (TG-SEC-07): "web" grubu ve panel PreventRequestForgery kullanır; istisna listesi BOŞTUR ve
        // preventRequestForgery(except: …) kullanılmaz. Tek izinli istisna, imzası doğrulanan WhatsApp
        // webhook'udur (Dalga D2): o rota "web" grubuna değil, oturumsuz "site" grubuna X-Hub-Signature-256
        // doğrulayan ara katmanla konur (tests/Feature/Security/CsrfTest.php).

        // Ziyaretçi sayfaları: oturum, çerez ve CSRF yok; tam sayfa önbelleği (TG-APP-24).
        $middleware->group('site', [
            // Eski adresler sonda eğik çizgiliydi: /makaleler/ → 301 /makaleler (plan §4.12).
            RedirectTrailingSlash::class,
            // İçerik okunma sayacı CachePublicPage'in önünde: önbellekten sunulan sayfalar da sayılır (TG-APP-25,
            // docs/kararlar.md K-D3-01). Sayma, yanıt gönderildikten sonra (terminate) yapılır.
            CountPageView::class,
            CachePublicPage::class,
            SubstituteBindings::class,
        ]);
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request): bool => $request->is('api/*') || $request->expectsJson(),
        );
    })
    ->create()
    // Üretimde .env ve app-data/ public_html'in bir üst dizinindedir (bkz. App\Foundation\Application).
    ->useHostingLayout();
