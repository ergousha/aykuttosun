<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Kulliyat\KulliyatCatalog;
use App\Http\Controllers\Controller;
use App\Models\BookSeries;
use App\Support\Kulliyat\KulliyatPages;
use Illuminate\Contracts\View\View;

/**
 * GET /onizleme/kulliyat-serisi/{id} (TG-APP-03): /kitaplar sayfasının yalnızca bu seriyi gösteren hâli (taslak
 * seri de; eserlerinden yalnızca görünür olanlar), noindex.
 */
final class BookSeriesPreviewController extends Controller
{
    public function __invoke(KulliyatCatalog $catalog, KulliyatPages $pages, string $id): View
    {
        $series = $catalog->previewSeries((int) $id);

        abort_unless($series instanceof BookSeries, 404);

        return $pages->shelves($series, preview: true);
    }
}
