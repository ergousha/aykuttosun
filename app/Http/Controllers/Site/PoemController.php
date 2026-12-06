<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Content\ContentOrder;
use App\Domain\Poetry\PoemCategory;
use App\Http\Controllers\Controller;
use App\Models\Poem;
use Illuminate\Contracts\View\View;

/**
 * Şiirler (İG §4.3): /siirler (1. sekme: Şiirler), /siirler/nutuklar, /siirler/hikmetler ve /siir/{slug} okuma
 * sayfası (Divân birleşik görünümü: PoemDivanController; önizleme: PoemPreviewController). Görünmeyen (taslak,
 * arşiv, zamanı gelmemiş, çöp kutusundaki) kayıt ziyaretçiye 404'tür.
 */
final class PoemController extends Controller
{
    public function index(string $category = PoemCategory::Siir->value): View
    {
        $resolved = PoemCategory::tryFrom($category);

        abort_unless($resolved instanceof PoemCategory, 404);

        return view('site.siir.index', [
            'category' => $resolved,
            'poems' => Poem::forListing($resolved)->get(),
            'manualOrder' => ContentOrder::isManual(Poem::ORDER_SETTING_KEY, Poem::DEFAULT_ORDER),
        ]);
    }

    public function show(string $slug): View
    {
        $poem = Poem::visible()->withSlug($slug)->first();

        abort_unless($poem instanceof Poem, 404);

        $neighbours = $poem->visibleNeighbours();

        return view('site.siir.show', [
            'poem' => $poem,
            'previous' => $neighbours->previous,
            'next' => $neighbours->next,
            'preview' => false,
        ]);
    }
}
