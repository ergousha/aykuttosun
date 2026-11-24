<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Kulliyat\KulliyatCatalog;
use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Models\BookSeries;
use App\Support\Kulliyat\KulliyatMeta;
use Illuminate\Contracts\View\View;

/**
 * Önizleme (TG-APP-03, K-A2-03): imzalı adres; taslak, zamanlanmış ve arşivdeki kayıt da görünür. Görünüm site
 * düzenini noindex ile kullanır. Seri önizlemesi /kitaplar sayfasının yalnızca o seriyi gösteren hâlidir.
 */
final class KulliyatPreviewController extends Controller
{
    public function __construct(
        private readonly KulliyatCatalog $catalog,
        private readonly KulliyatMeta $meta,
    ) {}

    public function book(string $id): View
    {
        $book = $this->catalog->previewBook((int) $id);

        abort_unless($book instanceof Book, 404);

        return KulliyatController::reader($book, $this->catalog, $this->meta, preview: true);
    }

    public function series(string $id): View
    {
        $series = $this->catalog->previewSeries((int) $id);

        abort_unless($series instanceof BookSeries, 404);

        $shelves = $this->catalog->shelves($series->id, includeHidden: true);

        return view('site.kulliyat.index', [
            'meta' => $this->meta->index($shelves, preview: true),
            'shelves' => $shelves,
        ]);
    }
}
