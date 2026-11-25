<?php

declare(strict_types=1);

namespace App\Support\PageCache;

use App\Domain\Operations\OperationSettings;
use App\Domain\Settings\Settings;
use App\Support\Csp\CspNonce;
use DateTimeInterface;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Sürümlü tam sayfa önbelleği (docs/uygulama-plani.md §4.4, TG-APP-24).
 *
 * - Yalnızca oturumsuz (oturum çerezi ve Authorization başlığı olmayan), sorgu dizesiz GET istekleri.
 * - Yalnızca 200, text/html, çerez yazmayan ve "Cache-Control: no-store" taşımayan yanıtlar saklanır.
 *   Bir sayfayı önbellekten çıkarmak için: PageCache::markUncacheable($response).
 * - Gövdedeki CSP nonce'u CspNonce::PLACEHOLDER ile saklanır; sunarken o isteğin nonce'u konur.
 * - PageCache::bump() sürümü artırır: tüm sayfalar anında geçersizleşir. HasPublication kullanan
 *   modeller ve ayarlar kaydedilince/silinince otomatik çağrılır; menü gibi diğer site verileri de çağırmalıdır.
 * - PageCache::bumpAt($tarih) ileri bir anı kaydeder; o an geçtikten sonraki ilk istekte sürüm artar.
 *   Zamanlanmış içerik böylece cron olmadan, saati gelince önbellekli sayfalarda da görünür (TG-APP-02).
 * - Anahtar (sürümüyle birlikte) sayfa üretilmeden ÖNCE alınır (bkz. CachePublicPage): üretim sırasında
 *   sürüm artarsa eski içerik eski sürümün anahtarıyla saklanır ve bir daha sunulmaz.
 */
final readonly class PageCache
{
    public const string HEADER = 'X-Page-Cache';

    public const string VERSION_KEY = 'page-cache:version';

    /** Sürümün artırılacağı ileri anlar (Unix zaman damgası, artan sırada). */
    public const string SCHEDULE_KEY = 'page-cache:scheduled';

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

    /**
     * Tüm tam sayfa önbelleğini verilen anda geçersiz kılar (ör. zamanlanmış yayın saati).
     * Geçmiş veya şimdiki an yok sayılır; o durumda kaydın kendisi zaten bump() çağırır.
     */
    public static function bumpAt(DateTimeInterface $at): void
    {
        app(self::class)->invalidateAt($at);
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

    public function invalidateAt(DateTimeInterface $at): void
    {
        $timestamp = $at->getTimestamp();

        if ($timestamp <= Carbon::now()->getTimestamp()) {
            return;
        }

        $this->withScheduleLock(function () use ($timestamp): void {
            $times = $this->scheduledTimes();
            $times[] = $timestamp;
            $times = array_values(array_unique($times));
            sort($times);

            $this->store()->forever(self::SCHEDULE_KEY, $times);
        }, required: true);
    }

    /**
     * @return list<int> sürümün artırılacağı ileri anlar
     */
    public function scheduledTimes(): array
    {
        $times = $this->store()->get(self::SCHEDULE_KEY);

        if (! is_array($times)) {
            return [];
        }

        return array_values(array_filter($times, is_int(...)));
    }

    /**
     * Geçerli sürüm. Kaydedilmiş bir an geçmişse önce sürüm artırılır.
     */
    public function version(): int
    {
        $this->releaseDueTimes();

        $version = $this->store()->get(self::VERSION_KEY);

        return is_numeric($version) ? (int) $version : 1;
    }

    /**
     * Önbellek açık mı: yapılandırma (PAGE_CACHE_ENABLED, acil durum anahtarı) VE Admin'in panel ayarı
     * (Site › Ayarlar, OperationSettings::PAGE_CACHE_ENABLED; varsayılan açık; docs/kararlar.md K-D3-05).
     *
     * Ayar yalnızca sayfa SAKLANIRKEN (put) okunur, istek başında okunmaz: önbellekten sunum ve hata/JSON yanıtları
     * veritabanına dokunmaz. Ayar kaydedilince sürüm arttığı için kapalıyken önbellekte sunulacak sayfa kalmaz.
     */
    public function enabled(): bool
    {
        if (! $this->configured()) {
            return false;
        }

        try {
            return app(Settings::class)->bool(OperationSettings::PAGE_CACHE_ENABLED, true);
        } catch (Throwable) {
            return false; // ayar okunamıyorsa (veritabanı yok) sayfa saklanmaz
        }
    }

    public function configured(): bool
    {
        return (bool) $this->config->get('page-cache.enabled', true);
    }

    public function isCacheableRequest(Request $request): bool
    {
        return $this->configured()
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

    /**
     * İsteğin geçerli sürümdeki anahtarı. Sayfa üretilmeden önce alınıp get() ve put()'a verilir.
     */
    public function key(Request $request): string
    {
        return 'page:'.$this->version().':'.hash('sha256', $request->getSchemeAndHttpHost().$request->getPathInfo());
    }

    /**
     * Önbellekteki sayfayı, nonce yer tutucusu verilen nonce ile değiştirilmiş olarak döndürür.
     */
    public function get(string $key, string $nonce): ?Response
    {
        $entry = $this->store()->get($key);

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

    /**
     * Yanıtı saklar. $key, sayfa üretilmeden önce key() ile alınmış olmalıdır.
     */
    public function put(string $key, Request $request, Response $response, string $nonce): bool
    {
        if (! $this->isCacheableRequest($request) || ! $this->isCacheableResponse($response) || ! $this->enabled()) {
            return false;
        }

        $body = (string) $response->getContent();

        if ($nonce !== '') {
            $body = str_replace($nonce, CspNonce::PLACEHOLDER, $body);
        }

        return $this->store()->put($key, [
            'body' => $body,
            'content_type' => (string) $response->headers->get('Content-Type'),
        ], $this->ttl());
    }

    private function releaseDueTimes(): void
    {
        $times = $this->scheduledTimes();
        $now = Carbon::now()->getTimestamp();

        if ($times === [] || $times[0] > $now) {
            return;
        }

        $this->withScheduleLock(function () use ($now): void {
            $times = $this->scheduledTimes();
            $remaining = array_values(array_filter($times, static fn (int $time): bool => $time > $now));

            if ($remaining === $times) {
                return; // başka bir istek az önce işledi
            }

            $this->store()->forever(self::SCHEDULE_KEY, $remaining);
            $this->invalidate();
        }, required: false);
    }

    /**
     * Zaman listesini kilit altında değiştirir. Kilit alınamazsa: required ise kilitsiz çalışır
     * (yayın kaydı başarısız olmamalı), değilse atlanır (sonraki istek yeniden dener).
     *
     * @param  callable(): void  $callback
     */
    private function withScheduleLock(callable $callback, bool $required): void
    {
        $store = $this->store()->getStore();

        if (! $store instanceof LockProvider) {
            $callback();

            return;
        }

        try {
            $store->lock(self::SCHEDULE_KEY.':lock', 10)->block(3, $callback);
        } catch (LockTimeoutException) {
            if ($required) {
                $callback();
            }
        }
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
