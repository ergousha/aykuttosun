<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\TalkSeries;
use Illuminate\Contracts\View\View;

/**
 * /onizleme/sohbet/{id} (TG-APP-03): taslak ve zamanlanmış seri de önizlenir; imza VerifyPreviewSignature'da
 * denetlenir, sayfa noindex'tir.
 */
final class TalkSeriesPreviewController extends Controller
{
    public function __invoke(string $id): View
    {
        $series = TalkSeries::forPreview((int) $id)->first();

        abort_unless($series instanceof TalkSeries, 404);

        return view('site.sohbet.show', ['series' => $series, 'preview' => true]);
    }
}
