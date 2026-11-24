<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Saying;
use App\Support\Content\PreviewRecords;
use Illuminate\Contracts\View\View;

/**
 * Söz önizlemesi (TG-APP-03): sözler sayfasındaki kart ve ana sayfanın "Günün Sözü" kartı bu kayıtla.
 */
final class SayingPreviewController extends Controller
{
    public function __invoke(PreviewRecords $records, string $id): View
    {
        return view('site.sozler.onizleme', ['saying' => $records->record(Saying::class, $id, ['media.variants'])]);
    }
}
