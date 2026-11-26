<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\Health\HealthCheck;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\JsonResponse;

/**
 * GET /health (TG-ENV-06, TG-CFG-05): sürüm, veritabanı ve migration durumu. Sorun varsa 503; üretim veya
 * hazırlık ortamında APP_DEBUG=true ise 500 (deploy başarısız sayılır). Önbelleğe alınmaz.
 */
final class HealthController extends Controller
{
    public function __invoke(HealthCheck $health, Config $config, Application $app): JsonResponse
    {
        $headers = [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ];

        if ($app->environment(['production', 'staging']) && ($config->get('app.debug') === true || $config->get('security.debug_enabled') === true)) {
            return new JsonResponse(['status' => 'error'], 500, $headers);
        }

        $result = $health->run();

        return new JsonResponse($result, $result['status'] === 'ok' ? 200 : 503, $headers);
    }
}
