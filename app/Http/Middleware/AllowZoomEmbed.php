<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Csp\ContentSecurityPolicy;
use App\Support\Csp\CspNonce;
use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Yalnızca site içi gömülü Zoom odası sayfası (`GET /etkinlikler/tevhidhane/{slug}/katil`, #66, TG-SEC-09):
 *
 * - Permissions-Policy: yalnızca bu rotada `camera=(self), microphone=(self)` açılır.
 * - Cross-Origin-Opener-Policy: `same-origin`, Cross-Origin-Embedder-Policy: `credentialless` (SharedArrayBuffer).
 * - Content-Security-Policy: Zoom Meeting SDK kaynakları (`source.zoom.us`, `zoom.us`, `*.zoom.us`, `wss://*.zoom.us`,
 *   `zoom.com`, `*.zoom.com`, `wss://*.zoom.com`, `dmogdx0jrul3u.cloudfront.net`, `'wasm-unsafe-eval'`, `blob:`, `data:`)
 *   yalnızca bu rotaya eklenir; sitenin geri kalanı ve /panel etkilenmez.
 */
final readonly class AllowZoomEmbed
{
    public function __construct(
        private ContentSecurityPolicy $policy,
        private CspNonce $nonce,
        private Config $config,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        /** @var array<string, list<string>> $zoomDirectives */
        $zoomDirectives = $this->config->get('security.csp.zoom_embed', []);
        $overrides = [];

        if (isset($zoomDirectives['style-src'])) {
            $overrides['style-src'] = $zoomDirectives['style-src'];
            unset($zoomDirectives['style-src']);
        }

        if (! $response->headers->has('Content-Security-Policy')) {
            $response->headers->set(
                'Content-Security-Policy',
                $this->policy->forSite($this->nonce->value(), additions: $zoomDirectives, overrides: $overrides),
            );
        }

        $permissions = $this->config->get('security.zoom_embed_permissions_policy');

        if (is_string($permissions) && $permissions !== '') {
            $response->headers->set('Permissions-Policy', $permissions);
        }

        $response->headers->set('Cross-Origin-Opener-Policy', 'same-origin');
        $response->headers->set('Cross-Origin-Embedder-Policy', 'credentialless');

        return $response;
    }
}
