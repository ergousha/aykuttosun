<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Poem;
use Illuminate\Contracts\View\View;

/**
 * Şiirler (İG §4.3): /siirler listesi ve /siir/{slug} okuma sayfası (önizleme: PoemPreviewController). Görünüm
 * eski siteyle aynıdır (assets/app.js P.siirler / reader(…, poem)); baş etiketleri tools/build.js ile aynı.
 * Görünmeyen (taslak, arşiv, zamanı gelmemiş, çöp kutusundaki) şiir ziyaretçiye 404'tür.
 */
final class PoemController extends Controller
{
    public function index(): View
    {
        return view('site.siir.index', ['poems' => Poem::forListing()->get()]);
    }

    public function show(string $slug): View
    {
        $poem = Poem::visible()->withSlug($slug)->first();

        abort_unless($poem instanceof Poem, 404);

        return view('site.siir.show', [
            'poem' => $poem,
            'previous' => $poem->previousVisible(),
            'next' => $poem->nextVisible(),
            'preview' => false,
        ]);
    }
}
