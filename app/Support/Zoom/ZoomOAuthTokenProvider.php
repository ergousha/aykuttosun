<?php

declare(strict_types=1);

namespace App\Support\Zoom;

use App\Exceptions\ZoomException;
use Illuminate\Cache\Repository as ConcreteCacheRepository;
use Illuminate\Contracts\Cache\LockProvider;
use Illuminate\Contracts\Cache\LockTimeoutException;
use Illuminate\Contracts\Cache\Repository as CacheRepository;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Zoom Server-to-Server OAuth erişim belirteci sağlayıcısı (#66, TG-SEC-16).
 * Tüm çağrılar Laravel Http facade'ı üzerinden (OutboundAllowlist) yapılır; belirteç süresi bitmeden önce yenilenir.
 */
final readonly class ZoomOAuthTokenProvider
{
    private const int EXPIRY_SAFETY_MARGIN_SECONDS = 120;

    private const int MIN_CACHE_TTL_SECONDS = 60;

    private const int REFRESH_LOCK_SECONDS = 10;

    private const int REFRESH_LOCK_WAIT_SECONDS = 5;

    private const float MIN_REQUEST_TIMEOUT_SECONDS = 0.1;

    public function __construct(
        private ZoomConfig $config,
        private CacheRepository $cache,
    ) {}

    public function token(
        bool $forceRefresh = false,
        int|float|null $timeout = null,
        ?int $lockWaitSeconds = null,
        ?float $deadline = null,
    ): string {
        if (! $this->config->hasOAuthCredentials()) {
            throw ZoomException::notConfigured();
        }

        $cacheKey = $this->cacheKey();

        if (! $forceRefresh) {
            $cached = $this->readCachedToken($cacheKey);

            if ($cached !== null) {
                return $cached;
            }
        }

        $store = $this->cache instanceof ConcreteCacheRepository ? $this->cache->getStore() : null;

        if (! $store instanceof LockProvider) {
            return $this->fetchAndCache($cacheKey, $this->resolveTimeout($timeout, $deadline));
        }

        $waitSeconds = $this->resolveLockWaitSeconds($lockWaitSeconds, $deadline);

        try {
            /** @var string $token */
            $token = $store
                ->lock($cacheKey.':refresh', self::REFRESH_LOCK_SECONDS)
                ->block($waitSeconds, function () use ($cacheKey, $forceRefresh, $timeout, $deadline): string {
                    if (! $forceRefresh) {
                        $cached = $this->readCachedToken($cacheKey);

                        if ($cached !== null) {
                            return $cached;
                        }
                    }

                    return $this->fetchAndCache($cacheKey, $this->resolveTimeout($timeout, $deadline));
                });

            return $token;
        } catch (LockTimeoutException) {
            if (! $forceRefresh) {
                $cached = $this->readCachedToken($cacheKey);

                if ($cached !== null) {
                    return $cached;
                }
            }

            if ($deadline !== null) {
                throw ZoomException::oauthFailed();
            }

            return $this->fetchAndCache($cacheKey, $this->resolveTimeout($timeout, null));
        }
    }

    public function forget(): void
    {
        if (! $this->config->hasOAuthCredentials()) {
            return;
        }

        $this->cache->forget($this->cacheKey());
    }

    private function readCachedToken(string $cacheKey): ?string
    {
        $cached = $this->cache->get($cacheKey);

        return is_string($cached) && $cached !== '' ? $cached : null;
    }

    private function fetchAndCache(string $cacheKey, int|float|null $timeout = null): string
    {
        try {
            $response = Http::acceptJson()
                ->timeout($timeout ?? $this->config->timeout())
                ->withBasicAuth($this->config->clientId(), $this->config->clientSecret())
                ->asForm()
                ->post($this->config->oauthBaseUrl().'/oauth/token', [
                    'grant_type' => 'account_credentials',
                    'account_id' => $this->config->accountId(),
                ]);
        } catch (ConnectionException) {
            throw ZoomException::oauthFailed();
        }

        if (! $response->successful()) {
            throw ZoomException::oauthFailed($response->status());
        }

        $accessToken = $response->json('access_token');
        $expiresIn = $response->json('expires_in', 3600);

        if (! is_string($accessToken) || trim($accessToken) === '') {
            throw ZoomException::invalidResponse('OAuth belirteci');
        }

        $ttl = max(
            self::MIN_CACHE_TTL_SECONDS,
            (is_numeric($expiresIn) ? (int) $expiresIn : 3600) - self::EXPIRY_SAFETY_MARGIN_SECONDS,
        );

        $this->cache->put($cacheKey, $accessToken, $ttl);

        return $accessToken;
    }

    private function resolveTimeout(int|float|null $timeout, ?float $deadline): int|float|null
    {
        if ($deadline === null) {
            return $timeout;
        }

        $remaining = $deadline - microtime(true);

        if ($remaining < self::MIN_REQUEST_TIMEOUT_SECONDS) {
            throw ZoomException::oauthFailed();
        }

        $cap = $timeout ?? $this->config->timeout();

        return min((float) $cap, $remaining);
    }

    private function resolveLockWaitSeconds(?int $lockWaitSeconds, ?float $deadline): int
    {
        $wait = max(0, $lockWaitSeconds ?? self::REFRESH_LOCK_WAIT_SECONDS);

        if ($deadline === null) {
            return $wait;
        }

        $remaining = $deadline - microtime(true);

        if ($remaining < self::MIN_REQUEST_TIMEOUT_SECONDS) {
            throw ZoomException::oauthFailed();
        }

        return min($wait, (int) floor($remaining));
    }

    private function cacheKey(): string
    {
        return 'zoom:oauth:'.hash('sha256', $this->config->accountId().'|'.$this->config->clientId());
    }
}
