<?php

declare(strict_types=1);

namespace App\Support\PageCache;

use App\Support\Csp\CspNonce;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Sürümlü tam sayfa önbelleği (docs/uygulama-plani.md §4.4, TG-APP-24).
 *
 * - Yalnızca oturumsuz (oturum çerezi ve Authorization başlığı olmayan), sorgu dizesiz GET istekleri.
 * - Yalnızca 200, text/html, çerez yazmayan ve "Cache-Control: no-store" taşımayan yanıtlar saklanır.
 *   Bir sayfayı önbellekten çıkarmak için: PageCache::markUncacheable($response).
 * - Gövdedeki CSP nonce'u CspNonce::PLACEHOLDER ile saklanır; sunarken o isteğin nonce'u konur.
 * - PageCache::bump() sürümü artırır: tüm sayfalar anında geçersizleşir. HasPublication kullanan
 *   modeller ve ayarlar kaydedilince/silinince otomatik çağrılır; menü gibi diğer site verileri de çağırmalıdır.
 */
final readonly class PageCache
{
    public const string HEADER = 'X-Page-Cache';

    public const string VERSION_KEY = 'page-cache:version';

    public function __construct(
        private CacheFactory $caches,
        private Config $config,
    ) {}

    /**
     * Tüm tam sayfa önbelleğini geçersiz kılar.
     */
    public static function bump(): void
    {
        app(self::class)->invalidate();
    }

    public static function markUncacheable(Response $response): Response
    {
        $response->headers->addCacheControlDirective('no-store');

        return $response;
    }

    public function invalidate(): void
    {
        $store = $this->store();

        if ($store->get(self::VERSION_KEY) === null) {
            $store->forever(self::VERSION_KEY, 1);
        }

        $store->increment(self::VERSION_KEY);
    }

    public function version(): int
    {
        $version = $this->store()->get(self::VERSION_KEY);

        return is_numeric($version) ? (int) $version : 1;
    }

    public function enabled(): bool
    {
        return (bool) $this->config->get('page-cache.enabled', true);
    }

    public function isCacheableRequest(Request $request): bool
    {
        return $this->enabled()
            && $request->isMethod('GET')
            && $request->getQueryString() === null
            && ! $request->headers->has('Authorization')
            && ! $request->cookies->has($this->sessionCookieName());
    }

    public function isCacheableResponse(Response $response): bool
    {
        if ($response instanceof StreamedResponse || $response instanceof BinaryFileResponse) {
            return false;
        }

        return $response->getStatusCode() === 200
            && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')
            && ! $response->headers->hasCacheControlDirective('no-store')
            && $response->headers->getCookies() === []
            && $response->getContent() !== false;
    }

    public function key(Request $request): string
    {
        return 'page:'.$this->version().':'.hash('sha256', $request->getSchemeAndHttpHost().$request->getPathInfo());
    }

    /**
     * Önbellekteki sayfayı, nonce yer tutucusu verilen nonce ile değiştirilmiş olarak döndürür.
     */
    public function get(Request $request, string $nonce): ?Response
    {
        $entry = $this->store()->get($this->key($request));

        if (! is_array($entry) || ! is_string($entry['body'] ?? null) || ! is_string($entry['content_type'] ?? null)) {
            return null;
        }

        $response = new Response(
            str_replace(CspNonce::PLACEHOLDER, $nonce, $entry['body']),
            200,
            ['Content-Type' => $entry['content_type']],
        );
        $response->headers->set(self::HEADER, 'HIT');

        return $response;
    }

    public function put(Request $request, Response $response, string $nonce): bool
    {
        if (! $this->isCacheableRequest($request) || ! $this->isCacheableResponse($response)) {
            return false;
        }

        $body = (string) $response->getContent();

        if ($nonce !== '') {
            $body = str_replace($nonce, CspNonce::PLACEHOLDER, $body);
        }

        return $this->store()->put($this->key($request), [
            'body' => $body,
            'content_type' => (string) $response->headers->get('Content-Type'),
        ], $this->ttl());
    }

    private function store(): CacheRepository
    {
        $store = $this->config->get('page-cache.store');

        return $this->caches->store(is_string($store) ? $store : null);
    }

    private function ttl(): int
    {
        $ttl = $this->config->get('page-cache.ttl');

        return is_numeric($ttl) ? max(60, (int) $ttl) : 604800;
    }

    private function sessionCookieName(): string
    {
        $name = $this->config->get('session.cookie');

        return is_string($name) ? $name : 'laravel_session';
    }
}
