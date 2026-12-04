<?php

declare(strict_types=1);

namespace App\Support\Zoom;

use App\Exceptions\ZoomException;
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

    public function __construct(
        private ZoomConfig $config,
        private CacheRepository $cache,
    ) {}

    public function token(bool $forceRefresh = false): string
    {
        if (! $this->config->hasOAuthCredentials()) {
            throw ZoomException::notConfigured();
        }

        $cacheKey = $this->cacheKey();

        if (! $forceRefresh) {
            $cached = $this->cache->get($cacheKey);

            if (is_string($cached) && $cached !== '') {
                return $cached;
            }
        }

        try {
            $response = Http::acceptJson()
                ->timeout($this->config->timeout())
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

    public function forget(): void
    {
        if (! $this->config->hasOAuthCredentials()) {
            return;
        }

        $this->cache->forget($this->cacheKey());
    }

    private function cacheKey(): string
    {
        return 'zoom:oauth:'.hash('sha256', $this->config->accountId().'|'.$this->config->clientId());
    }
}
