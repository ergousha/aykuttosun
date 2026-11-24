<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * HTTP istekleri HTTPS'e yönlendirilir (TG-SEC-09). config('security.force_https'): production'da açık,
 * yerelde ve testlerde kapalı. GET/HEAD 301, diğer yöntemler gövde korunarak 308 ile yönlenir.
 */
final readonly class ForceHttps
{
    public function __construct(private Config $config) {}

    public function handle(Request $request, Closure $next): Response
    {
        if ($this->config->get('security.force_https') !== true || $request->isSecure()) {
            /** @var Response */
            return $next($request);
        }

        $status = $request->isMethodCacheable() ? 301 : 308;

        return new RedirectResponse('https://'.$request->getHttpHost().$request->getRequestUri(), $status);
    }
}
