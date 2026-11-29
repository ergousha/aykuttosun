<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Csp\ContentSecurityPolicy;
use App\Support\Csp\CspNonce;
use App\Support\Http\Turnstile;
use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Yalnızca katılım talebi formu sayfası: site CSP'sine Cloudflare Turnstile'ın betik ve çerçeve kaynağını ekler
 * (config security.csp.bot_challenge; TG-APP-15, TG-SEC-09; docs/kararlar.md K-D1-04). Diğer ziyaretçi sayfalarında
 * üçüncü taraf kaynak yoktur. Sahte sürücüde (testler) Turnstile yüklenmez, politika değişmez.
 *
 * Başlığı bu ara katman yazar; global SecurityHeaders var olan CSP başlığını korur (yalnızca yoksa ekler).
 */
final readonly class AllowBotChallenge
{
    public function __construct(
        private Turnstile $turnstile,
        private ContentSecurityPolicy $policy,
        private CspNonce $nonce,
        private Config $config,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        if ($this->turnstile->usesFake() || $response->headers->has('Content-Security-Policy')) {
            return $response;
        }

        /** @var array<string, list<string>> $additions */
        $additions = $this->config->get('security.csp.bot_challenge', []);
        $response->headers->set('Content-Security-Policy', $this->policy->forSite($this->nonce->value(), additions: $additions));

        return $response;
    }
}
