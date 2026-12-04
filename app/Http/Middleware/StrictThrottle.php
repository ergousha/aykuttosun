<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Support\Http\NamedRateLimit;
use Closure;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

/**
 * Adlandırılmış hız sınırını eşzamanlı isteklerde de tutan rota ara katmanı (TG-SEC-10, docs/kararlar.md K-DD-01):
 *
 *   Route::post('/etkinlik/{slug}/katilim', …)->middleware(StrictThrottle::class.':katilim');
 *
 * Laravel'in "throttle" ara katmanı önce denetler sonra sayar; aynı anda gelen istekler sayılmadan denetimden geçer
 * (30 paralel POST'tan 30'u da geçebiliyordu). Burada istek önce atomik olarak sayılır (NamedRateLimit), sırası
 * sınırın üstündeyse 429 (Türkçe hata sayfası, Retry-After) döner.
 */
final readonly class StrictThrottle
{
    public function __construct(private NamedRateLimit $limits) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next, string $name): Response
    {
        $retryAfter = $this->limits->attempt($name, $request);

        if ($retryAfter !== null) {
            if ($name === 'zoom-webhook') {
                Log::warning('Zoom webhook hız sınırı aşıldı (429).', [
                    'limiter' => $name,
                    'retry_after' => $retryAfter,
                ]);
            }

            throw new ThrottleRequestsException('Too Many Attempts.', headers: [
                'Retry-After' => $retryAfter,
                'X-RateLimit-Reset' => Carbon::now()->addSeconds($retryAfter)->getTimestamp(),
            ]);
        }

        return $next($request);
    }
}
