<?php

declare(strict_types=1);

namespace Tests\Senaryo\Http;

use App\Http\Middleware\ApplyTestingState;
use Illuminate\Contracts\Cache\Repository as Cache;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;

/**
 * POST /_test/saat — yalnızca APP_ENV=testing (routes/site/_testing.php). Uygulamanın saatini SONRAKİ
 * isteklerde değiştirir (ApplyTestingState ara katmanı uygular). Gövde (JSON), biri:
 *
 *   {"an": "2026-11-25T09:00:00+03:00"}  saati bu anda dondurur
 *   {"ileri": 60}                         saati 60 saniye ileri alır (donmuşsa donmuş anı, değilse kaydırmayı)
 *   {"sifirla": true}                     gerçek saate döner
 *
 * Yanıt: {"simdi": ISO 8601 (UTC), "donmus": bool, "fark": saniye}
 */
final readonly class ClockController
{
    public function __construct(private Cache $cache) {}

    public function __invoke(Request $request): JsonResponse
    {
        $clock = $this->clock();

        if ($request->boolean('sifirla')) {
            $this->cache->forget(ApplyTestingState::CLOCK_KEY);

            return $this->respond(['frozen' => null, 'offset' => 0]);
        }

        if ($request->filled('an')) {
            $at = $request->input('an');

            try {
                $clock = ['frozen' => Carbon::parse(is_string($at) ? $at : '')->getTimestamp(), 'offset' => 0];
            } catch (\Throwable) {
                throw ValidationException::withMessages(['an' => 'Geçerli bir ISO 8601 tarih-saat verin.']);
            }
        } elseif ($request->has('ileri')) {
            $seconds = $request->input('ileri');

            if (! is_int($seconds)) {
                throw ValidationException::withMessages(['ileri' => 'Saniye cinsinden bir tam sayı verin.']);
            }

            $clock = is_int($clock['frozen'])
                ? ['frozen' => $clock['frozen'] + $seconds, 'offset' => 0]
                : ['frozen' => null, 'offset' => $clock['offset'] + $seconds];
        } else {
            throw ValidationException::withMessages(['an' => '"an", "ileri" veya "sifirla" verin.']);
        }

        $this->cache->forever(ApplyTestingState::CLOCK_KEY, $clock);

        return $this->respond($clock);
    }

    /**
     * @return array{frozen: ?int, offset: int}
     */
    private function clock(): array
    {
        $clock = $this->cache->get(ApplyTestingState::CLOCK_KEY);

        return [
            'frozen' => is_array($clock) && is_int($clock['frozen'] ?? null) ? $clock['frozen'] : null,
            'offset' => is_array($clock) && is_int($clock['offset'] ?? null) ? $clock['offset'] : 0,
        ];
    }

    /**
     * @param  array{frozen: ?int, offset: int}  $clock
     */
    private function respond(array $clock): JsonResponse
    {
        $now = $clock['frozen'] !== null
            ? Carbon::createFromTimestamp($clock['frozen'])
            : Carbon::now()->addSeconds($clock['offset']);

        return new JsonResponse([
            'simdi' => $now->utc()->toIso8601String(),
            'donmus' => $clock['frozen'] !== null,
            'fark' => $clock['offset'],
        ]);
    }
}
