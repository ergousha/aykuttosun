<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Cache\Factory as CacheFactory;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\DetectsConcurrencyErrors;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use Throwable;

/**
 * Adlandırılmış hız sınırlayıcıyı (RateLimiter::for, App\Providers\SecurityServiceProvider) uygular: Livewire/Filament
 * eylemlerinde (giriş, parola sıfırlama) doğrudan, HTTP rotalarında App\Http\Middleware\StrictThrottle ile.
 * Sayaç anahtarı "throttle:ad" rota ara katmanınınkinden ayrıdır (o md5 kullanır; md5 mimari kuralla yasak).
 *
 * Eşzamanlı isteklerde de tutar (docs/kararlar.md K-DD-01): sayaç cache.limiter deposundadır (veritabanı: add() benzersiz
 * anahtarla INSERT IGNORE, increment() satır kilidiyle) ve istek ÖNCE sayılır, dönen sıra sınırla karşılaştırılır.
 * Laravel'in RateLimiter::increment()'i kullanılmaz: anahtar varken sayı 1 dönerse sayacı put() ile 1'e EZER; aynı anda
 * gelen isteklerde bu, başkalarının artışını siler (60 paralel aramanın 40'ı geçiyordu).
 */
final readonly class NamedRateLimit
{
    use DetectsConcurrencyErrors;

    /** Kilitlenme (deadlock) olursa sayma baştan denenir; pencere dönerken süresi dolan satır silinirken olabilir. */
    public const int CONCURRENCY_ATTEMPTS = 5;

    public function __construct(
        private RateLimiter $limiter,
        private CacheFactory $cache,
        private Config $config,
    ) {}

    /**
     * İsteği sayar; sınır aşıldıysa yeniden denemeye kadar kalan saniye, aşılmadıysa null. Reddedilen istek de sayılır;
     * pencere ilk istekte başlar, uzamaz.
     */
    public function attempt(string $name, Request $request): ?int
    {
        $callback = $this->limiter->limiter($name);

        if ($callback === null) {
            throw new InvalidArgumentException("Tanımsız hız sınırlayıcı: {$name}");
        }

        /** @var list<Limit> $limits */
        $limits = array_values(array_filter(Arr::wrap($callback($request)), static fn (mixed $limit): bool => $limit instanceof Limit));
        $retryAfter = null;

        foreach ($limits as $limit) {
            $key = $this->key($name, $limit);

            if ($this->count($key, $limit->decaySeconds) > $limit->maxAttempts) {
                $retryAfter = max($retryAfter ?? 1, $this->availableIn($key));
            }
        }

        return $retryAfter;
    }

    /**
     * Pencere içindeki sırası (1, 2, …). Yalnızca atomik add() ve increment(); okuyup yazma yok. Artırma son adımdır:
     * kilitlenmeyle yarıda kalan deneme sayılmamıştır, baştan denemek güvenlidir.
     */
    private function count(string $key, int $decaySeconds): int
    {
        return retry(
            self::CONCURRENCY_ATTEMPTS,
            fn (): int => $this->countOnce($key, $decaySeconds),
            static fn (int $attempt): int => random_int(5, 20) * $attempt,
            fn (Throwable $exception): bool => $this->causedByConcurrencyError($exception),
        );
    }

    private function countOnce(string $key, int $decaySeconds): int
    {
        $store = $this->store();
        $store->add($key.':timer', Carbon::now()->addSeconds($decaySeconds)->getTimestamp(), $decaySeconds);
        $store->add($key, 0, $decaySeconds);
        $hits = $store->increment($key);

        // Satır add() ile increment() arasında süresi dolup silindiyse yeni pencere açılır.
        if (! is_int($hits)) {
            $store->add($key, 0, $decaySeconds);
            $hits = $store->increment($key);
        }

        return is_int($hits) ? $hits : PHP_INT_MAX;
    }

    private function availableIn(string $key): int
    {
        $until = $this->store()->get($key.':timer');

        return max(1, (is_numeric($until) ? (int) $until : 0) - Carbon::now()->getTimestamp());
    }

    private function store(): Repository
    {
        $name = $this->config->get('cache.limiter');

        return $this->cache->store(is_string($name) && $name !== '' ? $name : null);
    }

    private function key(string $name, Limit $limit): string
    {
        return 'named-rate-limit:'.hash('sha256', $name.'|'.$limit->key);
    }
}
