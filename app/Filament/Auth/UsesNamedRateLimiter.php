<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use App\Support\Http\NamedRateLimit;
use DanHarrin\LivewireRateLimiting\Exceptions\TooManyRequestsException;
use Filament\Pages\SimplePage;

/**
 * Filament kimlik sayfalarının yerleşik "IP başına N deneme" sınırını adlandırılmış hız sınırlayıcıyla
 * değiştirir (TG-SEC-10). Sınırlayıcılar App\Providers\SecurityServiceProvider'da tanımlıdır.
 *
 * @phpstan-require-extends SimplePage
 */
trait UsesNamedRateLimiter
{
    abstract protected static function rateLimiterName(): string;

    /**
     * Filament'in WithRateLimiting::rateLimit() imzası korunur; $maxAttempts ve $decaySeconds yok sayılır,
     * sınırları adlandırılmış sınırlayıcı belirler.
     *
     * @param  int  $maxAttempts
     * @param  int  $decaySeconds
     * @param  string|null  $method
     * @param  string|null  $component
     *
     * @throws TooManyRequestsException
     */
    protected function rateLimit($maxAttempts, $decaySeconds = 60, $method = null, $component = null): void
    {
        $seconds = app(NamedRateLimit::class)->attempt(static::rateLimiterName(), request());

        if ($seconds !== null) {
            throw new TooManyRequestsException($component ?? static::class, $method ?? 'submit', (string) request()->ip(), $seconds);
        }
    }
}
