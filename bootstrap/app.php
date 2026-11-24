<?php

use App\Foundation\Application;
use App\Http\Middleware\ApplyTestingState;
use App\Http\Middleware\CachePublicPage;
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
        // Yalnızca APP_ENV=testing: senaryo testlerinin saatini uygular (TG-TST-05); diğer ortamlarda etkisizdir.
        $middleware->prepend(ApplyTestingState::class);

        // Ziyaretçi sayfaları: oturum, çerez ve CSRF yok; tam sayfa önbelleği (TG-APP-24).
        // Güvenlik başlıkları (Dalga B1) bu grubun BAŞINA eklenir ki önbellekten sunulan yanıtlara da uygulansın.
        $middleware->group('site', [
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
