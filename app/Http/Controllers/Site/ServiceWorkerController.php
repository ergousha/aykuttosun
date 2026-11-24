<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Site\ServiceWorker;
use App\Support\Site\SiteShell;
use Illuminate\Http\Response;

/**
 * /sw.js: kök kapsamlı service worker (TG-APP-23). Tarayıcı her açılışta güncelini sorsun diye önbelleğe
 * alınmaz (eski _headers kuralı: no-cache, no-store, must-revalidate).
 */
final class ServiceWorkerController extends Controller
{
    public function __invoke(SiteShell $shell): Response
    {
        return new Response(ServiceWorker::fromApplication($shell)->script(), 200, [
            'Content-Type' => 'application/javascript; charset=utf-8',
            'Cache-Control' => 'no-cache, no-store, must-revalidate',
            'Service-Worker-Allowed' => '/',
        ]);
    }
}
