<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Eski adresler sonda eğik çizgiyle yayındaydı (/makaleler/). Yeni adresler eğik çizgisizdir; eski biçim 301 ile
 * yönlenir (docs/uygulama-plani.md §4.12), sorgu dizesi korunur. Üretimde public/.htaccess aynı işi Apache'de
 * yapar; bu ara katman PHP tarafında (testler, .htaccess'in okunmadığı sunucular) aynı davranışı garanti eder.
 */
final class RedirectTrailingSlash
{
    public function handle(Request $request, Closure $next): Response
    {
        $path = $request->getPathInfo();

        if ($path !== '/' && str_ends_with($path, '/') && $request->isMethodSafe()) {
            $target = '/'.trim($path, '/');

            // "//alan.com" biçimi protokolsüz dış adres olurdu: yalnızca site içi yola yönlenir.
            $target = '/'.ltrim($target, '/');
            $query = $request->getQueryString();

            return new RedirectResponse($target.($query !== null ? '?'.$query : ''), 301);
        }

        /** @var Response */
        return $next($request);
    }
}
