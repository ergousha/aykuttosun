<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Domain\Publishing\PreviewUrl;
use App\Support\Csp\ContentSecurityPolicy;
use App\Support\Csp\CspNonce;
use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Güvenlik başlıkları (TG-SEC-09): nonce tabanlı CSP, HSTS, X-Content-Type-Options, Referrer-Policy,
 * Permissions-Policy, X-Frame-Options / frame-ancestors. X-Powered-By kaldırılır.
 *
 * GLOBAL ara katmandır ve en dışta çalışır (bootstrap/app.php): "site" grubundaki CachePublicPage'in
 * önünde olduğu için önbellekten sunulan (HIT) yanıtlar, hata sayfaları ve panel yanıtları da başlıkları
 * alır. Nonce isteğe özeldir (CspNonce, scoped); Vite ve Filament/Livewire etiketleri aynı değeri kullanır.
 *
 * Bakım sayfası (`down --render errors::503`, deploy sonrası adımlar) bakım açılırken bir kez çizilir ve her istekte
 * aynı gövdeyle sunulur; içindeki eski nonce, bu isteğin nonce'uyla değiştirilir.
 */
final readonly class SecurityHeaders
{
    public function __construct(
        private CspNonce $nonce,
        private ContentSecurityPolicy $policy,
        private Vite $vite,
        private Config $config,
        private Application $app,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $nonce = $this->nonce->value();

        // @vite, @filamentScripts ve @livewireScripts etiketleri nonce'u Vite::cspNonce()'tan alır.
        $this->vite->useCspNonce($nonce);

        /** @var Response $response */
        $response = $next($request);

        if ($response->getStatusCode() === 503 && $this->app->isDownForMaintenance()) {
            $this->refreshPrerenderedNonce($response, $nonce);
        }

        $headers = $response->headers;
        $isPreview = $this->isPreview($request);

        if (! $headers->has('Content-Security-Policy')) {
            $headers->set('Content-Security-Policy', $this->isPanel($request)
                ? $this->policy->forPanel($nonce)
                : $this->policy->forSite($nonce, frameableBySelf: $isPreview));
        }

        $headers->set('X-Content-Type-Options', 'nosniff');
        $headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        $headers->set('X-Frame-Options', $isPreview ? 'SAMEORIGIN' : 'DENY');
        $headers->set('Cross-Origin-Opener-Policy', 'same-origin');

        if (! $headers->has('Permissions-Policy')) {
            $headers->set('Permissions-Policy', $this->string('security.permissions_policy'));
        }

        if ($request->isSecure()) {
            $headers->set('Strict-Transport-Security', $this->hsts());
        }

        $headers->remove('X-Powered-By');
        header_remove('X-Powered-By');

        return $response;
    }

    private function refreshPrerenderedNonce(Response $response, string $nonce): void
    {
        $content = $response->getContent();

        if (is_string($content) && $content !== '') {
            $response->setContent(
                preg_replace('/\bnonce="[A-Za-z0-9_\-+\/=]*"/', 'nonce="'.$nonce.'"', $content) ?? $content,
            );
        }
    }

    private function isPanel(Request $request): bool
    {
        return $request->is('panel', 'panel/*');
    }

    private function isPreview(Request $request): bool
    {
        return $request->is(ltrim(PreviewUrl::PATH_PREFIX, '/').'/*');
    }

    private function hsts(): string
    {
        $value = 'max-age='.$this->int('security.hsts.max_age');

        return $this->config->get('security.hsts.include_subdomains') === true ? $value.'; includeSubDomains' : $value;
    }

    private function string(string $key): string
    {
        $value = $this->config->get($key);

        return is_string($value) ? $value : '';
    }

    private function int(string $key): int
    {
        $value = $this->config->get($key);

        return is_int($value) ? $value : 0;
    }
}
