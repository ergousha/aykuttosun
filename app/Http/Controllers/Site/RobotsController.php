<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Site\SiteShell;
use Illuminate\Http\Response;

/**
 * /robots.txt (docs/kararlar.md K-CE-08): eski statik dosya gibi her şeye izin verir; site haritası adresi APP_URL'den.
 */
final class RobotsController extends Controller
{
    public function __invoke(SiteShell $shell): Response
    {
        return new Response("User-agent: *\nDisallow:\n\nSitemap: ".$shell->canonicalUrl('/sitemap.xml')."\n", 200, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
        ]);
    }
}
