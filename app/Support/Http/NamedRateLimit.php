<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Cache\RateLimiter;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use InvalidArgumentException;

/**
 * Adlandırılmış hız sınırlayıcıyı (RateLimiter::for, App\Providers\SecurityServiceProvider) HTTP ara katmanı
 * olmadan uygular: Livewire/Filament eylemleri (giriş, parola sıfırlama) rota ara katmanından geçmez.
 * Sayaç anahtarı "throttle:ad" rota ara katmanınınkinden ayrıdır (o md5 kullanır; md5 mimari kuralla yasak).
 */
final readonly class NamedRateLimit
{
    public function __construct(private RateLimiter $limiter) {}

    /**
     * Sınır aşılmışsa yeniden denemeye kadar kalan saniye; aşılmamışsa denemeyi sayar ve null döner.
     */
    public function attempt(string $name, Request $request): ?int
    {
        $callback = $this->limiter->limiter($name);

        if ($callback === null) {
            throw new InvalidArgumentException("Tanımsız hız sınırlayıcı: {$name}");
        }

        /** @var list<Limit> $limits */
        $limits = array_values(array_filter(Arr::wrap($callback($request)), static fn (mixed $limit): bool => $limit instanceof Limit));

        foreach ($limits as $limit) {
            $key = $this->key($name, $limit);

            if ($this->limiter->tooManyAttempts($key, $limit->maxAttempts)) {
                return max(1, $this->limiter->availableIn($key));
            }
        }

        foreach ($limits as $limit) {
            $this->limiter->hit($this->key($name, $limit), $limit->decaySeconds);
        }

        return null;
    }

    private function key(string $name, Limit $limit): string
    {
        return 'named-rate-limit:'.hash('sha256', $name.'|'.$limit->key);
    }
}
