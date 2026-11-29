<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\Response;

/**
 * YALNIZCA APP_ENV=testing: senaryo testlerinin (Cypress) uygulama durumunu isteğe uygular (TG-TST-05).
 * Diğer ortamlarda hiçbir şey yapmadan geçer.
 *
 * - Saat: POST /_test/saat ile önbelleğe yazılan saat (dondurulmuş an veya ileri kaydırma) Carbon'a
 *   uygulanır; oturum süresi, yayın zamanı ve giriş bekleme süreleri bu saate göre işler. Global ara
 *   katmanların başındadır ki oturum ve diğer ara katmanlar da aynı saati görsün.
 * - Ön yüz: Vite geliştirme sunucusunun `public/hot` dosyası yok sayılır; senaryolar derlenmiş varlıklarla
 *   (public/build) koşar. Ana checkout'ta Vite açıkken de senaryo konteyneri localhost:5173'e erişemez.
 */
final readonly class ApplyTestingState
{
    public const string CLOCK_KEY = 'testing:clock';

    public function __construct(
        private Application $app,
        private Cache $cache,
        private Vite $vite,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->app->environment('testing')) {
            $this->applyClock();
            $this->vite->useHotFile($this->app->storagePath('framework/testing/vite.hot'));
        }

        /** @var Response */
        return $next($request);
    }

    private function applyClock(): void
    {
        $clock = $this->cache->get(self::CLOCK_KEY);

        if (! is_array($clock)) {
            return;
        }

        if (is_int($clock['frozen'] ?? null)) {
            Carbon::setTestNow(Carbon::createFromTimestamp($clock['frozen']));

            return;
        }

        if (is_int($clock['offset'] ?? null) && $clock['offset'] !== 0) {
            Carbon::setTestNow(Carbon::now()->addSeconds($clock['offset']));
        }
    }
}
