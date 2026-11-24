<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\TalkSeries;
use Illuminate\Contracts\View\View;

/**
 * Sohbet serileri ve podcastler (İG 4.6, plan §4.12): /sohbetler, /sohbet/{slug}, /podcastler ve imzalı önizleme
 * /onizleme/sohbet/{id}. Görünmeyen (taslak, zamanlanmış, arşiv, çöp kutusu) seri ziyaretçiye 404'tür.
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

    /**
     * TG-APP-13: Spotify veya Apple Podcasts bağlantısı olan görünür seriler; ayrı veri girilmez.
     */
    public function podcasts(): View
    {
        return view('site.sohbet.podcastler', ['series' => TalkSeries::visible()->withPodcast()->ordered()->get()]);
    }

    /**
     * TG-APP-03: taslak ve zamanlanmış seri de önizlenir (imza VerifyPreviewSignature'da denetlenir).
     */
    public function preview(string $id): View
    {
        $series = TalkSeries::forPreview((int) $id)->first();

        abort_unless($series instanceof TalkSeries, 404);

        return view('site.sohbet.show', ['series' => $series, 'preview' => true]);
    }
}
