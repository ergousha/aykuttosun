<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Sayings\SayingList;
use Illuminate\Contracts\View\View;

/**
 * Sözler sayfası (C4, İG §4.4/§7): görünen sözler aktif sıralamasıyla; arama, sıralama ve "Rastgele" istemci tarafında.
 */
final class SayingsController extends Controller
{
    public function __invoke(SayingList $sayings): View
    {
        return view('site.sozler.index', [
            'sayings' => $sayings->published(),
            'manualOrder' => $sayings->isManualOrder(),
        ]);
    }
}
