<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Eski statik sitenin dosya yolları (/index.html, /makale/{slug}/index.html …): eski sunucu her sayfanın dosyasını da
 * doğrudan sunardı; yer imi veya paylaşılmış bağlantı olarak kalmış olabilirler. Tek adımda (301) eğik çizgisiz yeni
 * adrese gider, sorgu dizesi korunur (plan §4.12, docs/kararlar.md K-DD-06). Hedef var mı, yeni rota karar verir.
 */
final class LegacyIndexFileController extends Controller
{
    public const string FILE = 'index.html';

    public function __invoke(Request $request): RedirectResponse
    {
        $directory = substr($request->getPathInfo(), 0, -strlen(self::FILE));
        $target = '/'.trim($directory, '/');
        $query = $request->getQueryString();

        return new RedirectResponse($target.($query !== null ? '?'.$query : ''), 301);
    }
}
