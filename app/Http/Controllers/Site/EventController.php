<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\Events\EventCatalog;
use App\Support\Events\EventPages;
use Illuminate\Contracts\View\View;

/**
 * Açık Etkinlikler (#65): /etkinlikler (kayıt gerektirmeyen yaklaşan görünür etkinlikler) ve /etkinlik/{slug}.
 * Sayfalar "site" grubundadır (tam sayfa önbelleği, JSON-LD ve sitemap.xml dâhil). Tevhidhâne (kayıtlı) etkinlikler
 * bu rotalarda gösterilmez (404).
 */
final class EventController extends Controller
{
    public function index(EventPages $pages): View
    {
        return $pages->index();
    }

    public function show(string $slug, EventCatalog $catalog, EventPages $pages): View
    {
        $event = $catalog->findVisibleOpen($slug);

        abort_unless($event instanceof Event, 404);

        return $pages->show($event);
    }
}
