<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\Events\EventCatalog;
use App\Support\Events\EventPages;
use Illuminate\Contracts\View\View;

/**
 * /onizleme/etkinlik/{id} (TG-APP-03): taslak, zamanlanmış ve çöp kutusundaki etkinlik de önizlenir; imza
 * VerifyPreviewSignature'da denetlenir, sayfa noindex'tir.
 */
final class EventPreviewController extends Controller
{
    public function __invoke(string $id, EventCatalog $catalog, EventPages $pages): View
    {
        $event = $catalog->forPreview((int) $id);

        abort_unless($event instanceof Event, 404);

        return $pages->show($event, preview: true);
    }
}
