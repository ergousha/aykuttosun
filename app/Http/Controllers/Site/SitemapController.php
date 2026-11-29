<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Site\Sitemap;
use Illuminate\Http\Response;

/**
 * /sitemap.xml (docs/kararlar.md K-CE-08). Eski sitede statik dosyaydı; artık görünen içerikten üretilir.
 *
 * Belge betik ve HTML içermeyen XML'dir. Tarayıcı ham XML'i kendi görüntüleyicisiyle satır içi stil ekleyerek
 * çizer; sitenin nonce'lu CSP'si bunu engelleyip konsola hata yazıyordu. Bu yanıtın politikası yalnızca o stile
 * izin verir, başka hiçbir kaynağa değil (SecurityHeaders var olan CSP başlığını korur).
 */
final class SitemapController extends Controller
{
    public function __invoke(Sitemap $sitemap): Response
    {
        return new Response($sitemap->xml(), 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Cache-Control' => 'public, max-age=3600',
            'Content-Security-Policy' => "default-src 'none'; style-src 'unsafe-inline'; img-src data:; frame-ancestors 'none'; base-uri 'none'; form-action 'none'",
        ]);
    }
}
