<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Health\HealthCheck;
use Illuminate\Http\JsonResponse;

/**
 * GET /health (TG-ENV-06): sürüm, veritabanı ve migration durumu. Sorun varsa 503. Önbelleğe alınmaz.
 */
final class HealthController extends Controller
{
    public function __invoke(HealthCheck $health): JsonResponse
    {
        $result = $health->run();

        return new JsonResponse($result, $result['status'] === 'ok' ? 200 : 503, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
