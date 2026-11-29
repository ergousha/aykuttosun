<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Csp\CspNonce;
use App\Support\PageCache\PageCache;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Ziyaretçi sayfalarını tam sayfa önbelleğinden sunar ve uygun yanıtları saklar ("site" ara katman
 * grubunda). Önbellekten sunulan yanıt "X-Page-Cache: HIT", üretilen yanıt "X-Page-Cache: MISS" taşır.
 *
 * Güvenlik başlıkları ve istatistik sayacı bu ara katmanın DIŞINDA (önünde) çalışmalıdır ki önbellekten
 * sunulan yanıtlara da uygulansın.
 */
final readonly class CachePublicPage
{
    public function __construct(
        private PageCache $pageCache,
        private CspNonce $nonce,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        if (! $this->pageCache->isCacheableRequest($request)) {
            /** @var Response */
            return $next($request);
        }

        // Anahtar üretimden önce alınır: sayfa üretilirken içerik kaydedilip sürüm artarsa, eski içerik
        // yeni sürümün anahtarına yazılmaz.
        $key = $this->pageCache->key($request);
        $cached = $this->pageCache->get($key, $this->nonce->value());

        if ($cached instanceof Response) {
            return $cached;
        }

        /** @var Response $response */
        $response = $next($request);

        $this->pageCache->put($key, $request, $response, $this->nonce->value());
        $response->headers->set(PageCache::HEADER, 'MISS');

        return $response;
    }
}
