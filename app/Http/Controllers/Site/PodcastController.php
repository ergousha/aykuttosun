<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\TalkSeries;
use Illuminate\Contracts\View\View;

/**
 * /podcastler (TG-APP-13): Spotify veya Apple Podcasts bağlantısı olan görünür sohbet serileri; ayrı veri girilmez.
 */
final class PodcastController extends Controller
{
    public function __invoke(): View
    {
        return view('site.sohbet.podcastler', ['series' => TalkSeries::visible()->withPodcast()->ordered()->get()]);
    }
}
