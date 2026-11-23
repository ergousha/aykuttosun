<?php

declare(strict_types=1);

namespace App\Domain\Publishing;

use Closure;
use DateTimeImmutable;
use DateTimeInterface;
use InvalidArgumentException;
use SensitiveParameter;

/**
 * İmzalı, süreli önizleme adresi (TG-APP-03).
 *
 * Adres biçimi: {base}/onizleme/{tür}/{kimlik}?expires={unix}&signature={hmac-sha256}
 * İmza tür, kimlik ve son kullanma zamanını kapsar; anahtar uygulama anahtarıdır (APP_KEY).
 * Rota ve görünüm içerik modüllerine aittir; rotada App\Http\Middleware\VerifyPreviewSignature kullanılır.
 */
final readonly class PreviewUrl
{
    public const string PATH_PREFIX = '/onizleme';

    public const int DEFAULT_TTL_MINUTES = 60;

    /** @var Closure(): DateTimeInterface */
    private Closure $clock;

    /**
     * @param  (Closure(): DateTimeInterface)|null  $clock
     */
    public function __construct(
        #[SensitiveParameter] private string $key,
        private string $baseUrl = '',
        private int $ttlMinutes = self::DEFAULT_TTL_MINUTES,
        ?Closure $clock = null,
    ) {
        if ($key === '') {
            throw new InvalidArgumentException('Önizleme imzası için anahtar gereklidir.');
        }

        $this->clock = $clock ?? static fn (): DateTimeInterface => new DateTimeImmutable;
    }

    /**
     * @param  string  $type  içerik türü, rota parçası olarak (ör. "makale"); [a-z0-9-]
     */
    public function generate(string $type, int|string $id, ?int $ttlMinutes = null): string
    {
        $this->assertSegment($type);
        $this->assertSegment((string) $id);

        $expires = $this->now()->getTimestamp() + 60 * ($ttlMinutes ?? $this->ttlMinutes);

        return rtrim($this->baseUrl, '/').$this->path($type, $id).'?'.http_build_query([
            'expires' => $expires,
            'signature' => $this->signature($type, (string) $id, $expires),
        ]);
    }

    public function path(string $type, int|string $id): string
    {
        return self::PATH_PREFIX.'/'.$type.'/'.$id;
    }

    public function verify(string $type, int|string $id, int|string|null $expires, ?string $signature): bool
    {
        if ($signature === null || $expires === null || ! ctype_digit((string) $expires)) {
            return false;
        }

        $expiresAt = (int) $expires;

        if ($expiresAt < $this->now()->getTimestamp()) {
            return false;
        }

        return hash_equals($this->signature($type, (string) $id, $expiresAt), $signature);
    }

    /**
     * Tam adresi (veya yolu) doğrular.
     */
    public function verifyUrl(string $url): bool
    {
        $path = (string) parse_url($url, PHP_URL_PATH);
        $prefix = preg_quote(self::PATH_PREFIX, '#');

        if (preg_match('#^'.$prefix.'/([a-z0-9-]+)/([A-Za-z0-9-]+)$#', $path, $matches) !== 1) {
            return false;
        }

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

        $expires = $query['expires'] ?? null;
        $signature = $query['signature'] ?? null;

        return $this->verify(
            $matches[1],
            $matches[2],
            is_string($expires) ? $expires : null,
            is_string($signature) ? $signature : null,
        );
    }

    private function signature(string $type, string $id, int $expires): string
    {
        return hash_hmac('sha256', implode('|', ['preview', $type, $id, $expires]), $this->key);
    }

    private function assertSegment(string $segment): void
    {
        if (preg_match('/^[A-Za-z0-9-]+$/', $segment) !== 1) {
            throw new InvalidArgumentException(sprintf('Geçersiz önizleme adresi parçası: "%s".', $segment));
        }
    }

    private function now(): DateTimeInterface
    {
        return ($this->clock)();
    }
}
