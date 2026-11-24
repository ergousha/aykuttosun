<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\TalkSeries;
use Illuminate\Contracts\View\View;

/**
 * Sohbet serileri (İG 4.6, plan §4.12): /sohbetler ve /sohbet/{slug}. Görünmeyen (taslak, zamanlanmış, arşiv, çöp
 * kutusu) seri ziyaretçiye 404'tür. Podcastler: PodcastController; önizleme: TalkSeriesPreviewController.
 */
final class TalkSeriesController extends Controller
{
    public function index(): View
    {
        return view('site.sohbet.index', ['series' => TalkSeries::visible()->ordered()->get()]);
    }

    public function show(string $slug): View
    {
        $series = TalkSeries::visible()->withSlug($slug)->first();

        abort_unless($series instanceof TalkSeries, 404);

        return view('site.sohbet.show', ['series' => $series, 'preview' => false]);
    }
}
