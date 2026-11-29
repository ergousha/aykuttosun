<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Search\SiteSearch;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Site geneli arama sayfası GET /arama?q=… (TG-APP-22, docs/kararlar.md K-CE-05). Sorgu dizeli istekler tam
 * sayfa önbelleğine girmez (CachePublicPage); sayfa noindex'tir ve "arama" sınırıyla (StrictThrottle, K-DD-01)
 * sınırlıdır. Sorgulu yanıt "Cache-Control: no-store" taşır: service worker (TG-APP-23) ve tarayıcı arama
 * sonuçlarını saklamaz; çevrimdışıyken eski sonuç yerine çevrimdışı sayfası görünür (K-CD-04).
 */
final class SearchController extends Controller
{
    public function __invoke(Request $request, SiteSearch $search): Response
    {
        $raw = $request->input('q');
        $query = SiteSearch::clip(is_string($raw) ? $raw : '');

        $response = response()->view('site.arama.index', [
            'query' => $query,
            'searched' => SiteSearch::isSearchable($query),
            'groups' => $search->search($query),
        ]);

        if ($request->query->has('q')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
