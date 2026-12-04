<?php

declare(strict_types=1);

namespace App\Support\Http;

use App\Exceptions\OutboundRequestBlocked;
use Closure;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\UriInterface;

/**
 * Giden HTTP isteklerinin izin listesi (TG-SEC-16, docs/uygulama-plani.md §4.10). Laravel Http istemcisinin
 * GLOBAL Guzzle ara katmanıdır (App\Providers\SecurityServiceProvider): Http facade'ıyla yapılan her istek,
 * Http::fake() altındakiler dahil, buradan geçer.
 *
 * Liste config('services.outbound_allowlist'):
 *   "api.pwnedpasswords.com"         yalnızca https ve varsayılan port
 *   "*.example.com"                  alt alan adları (example.com'un kendisi değil), yalnızca https
 *   "http://mock-service:8090"       kökeni (şema + ana makine + port) birebir eşleşen adres
 */
final readonly class OutboundAllowlist
{
    /**
     * @param  list<string>  $allowed
     */
    public function __construct(private array $allowed) {}

    /**
     * @param  callable(RequestInterface, array<string, mixed>): mixed  $handler
     * @return Closure(RequestInterface, array<string, mixed>): mixed
     */
    public function __invoke(callable $handler): Closure
    {
        return function (RequestInterface $request, array $options) use ($handler): mixed {
            if (! $this->allows($request->getUri())) {
                throw OutboundRequestBlocked::for((string) $request->getUri()->withQuery('')->withUserInfo(''));
            }

            return $handler($request, $options);
        };
    }

    public function allows(UriInterface $uri): bool
    {
        $scheme = strtolower($uri->getScheme());
        $host = strtolower($uri->getHost());
        $port = $uri->getPort() ?? ($scheme === 'https' ? 443 : 80);

        foreach ($this->allowed as $entry) {
            $entry = strtolower(trim($entry));

            if (str_contains($entry, '://')) {
                $parts = parse_url($entry);

                if (is_array($parts)
                    && ($parts['scheme'] ?? null) === $scheme
                    && ($parts['host'] ?? null) === $host
                    && ($parts['port'] ?? ($scheme === 'https' ? 443 : 80)) === $port) {
                    return true;
                }

                continue;
            }

            if ($scheme !== 'https' || $port !== 443) {
                continue;
            }

            if ($entry === $host || (str_starts_with($entry, '*.') && str_ends_with($host, substr($entry, 1)))) {
                return true;
            }
        }

        return false;
    }
}
