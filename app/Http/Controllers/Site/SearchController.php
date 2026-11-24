<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Search\SiteSearch;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Site geneli arama sayfası GET /arama?q=… (TG-APP-22, docs/kararlar.md K-CE-05). Sorgu dizeli istekler tam
 * sayfa önbelleğine girmez (CachePublicPage); sayfa noindex'tir ve throttle:arama ile sınırlıdır.
 */
final class SearchController extends Controller
{
    public function __invoke(Request $request, SiteSearch $search): View
    {
        $raw = $request->input('q');
        $query = SiteSearch::clip(is_string($raw) ? $raw : '');

        return view('site.arama.index', [
            'query' => $query,
            'searched' => SiteSearch::isSearchable($query),
            'groups' => $search->search($query),
        ]);
    }
}
