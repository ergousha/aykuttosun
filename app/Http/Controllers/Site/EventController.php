<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\Events\EventCatalog;
use App\Support\Events\EventPages;
use Illuminate\Contracts\View\View;

/**
 * Etkinlikler (İG §4.7.1, plan §4.12): /etkinlikler (yaklaşanlar; bitenler kendiliğinden düşer) ve /etkinlik/{slug}.
 * Görünmeyen (taslak, zamanlanmış, arşiv, çöp kutusu) etkinlik 404. Sayfalar "site" grubundadır (tam sayfa önbelleği);
 * katılım formu ayrı adrestedir (EventRegistrationController, "web" grubu). Docs: K-D1-01, K-D1-02.
 */
final class EventController extends Controller
{
    public function index(EventPages $pages): View
    {
        return $pages->index();
    }

    public function show(string $slug, EventCatalog $catalog, EventPages $pages): View
    {
        $event = $catalog->findVisible($slug);

        abort_unless($event instanceof Event, 404);

        return $pages->show($event);
    }
}
