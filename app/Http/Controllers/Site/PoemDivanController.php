<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Content\ContentOrder;
use App\Domain\Poetry\PoemCategory;
use App\Http\Controllers\Controller;
use App\Models\Poem;
use Illuminate\Contracts\View\View;

/**
 * /siirler/divan: Nutuklar ve Hikmetler Divânı birleşik görünümü (her iki alt başlığı tek sorguda listeler).
 */
final class PoemDivanController extends Controller
{
    public function __invoke(): View
    {
        $entries = Poem::forDivanListing()->get();

        return view('site.siir.divan', [
            'nutuklar' => $entries->filter(static fn (Poem $poem): bool => $poem->category === PoemCategory::Nutuk)->values(),
            'hikmetler' => $entries->filter(static fn (Poem $poem): bool => $poem->category === PoemCategory::Hikmet)->values(),
            'manualOrder' => ContentOrder::isManual(Poem::ORDER_SETTING_KEY, Poem::DEFAULT_ORDER),
        ]);
    }
}
