<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Kulliyat\KulliyatCatalog;
use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Support\Kulliyat\KulliyatPages;
use Illuminate\Contracts\View\View;

/**
 * GET /onizleme/eser/{id} (TG-APP-03, K-A2-03): imzalı adres; taslak, zamanlanmış ve arşivdeki eser de görünür
 * (çöp kutusundaki değil). Görünüm okuyucudur, noindex.
 */
final class BookPreviewController extends Controller
{
    public function __invoke(KulliyatCatalog $catalog, KulliyatPages $pages, string $id): View
    {
        $book = $catalog->previewBook((int) $id);

        abort_unless($book instanceof Book, 404);

        return $pages->reader($book, preview: true);
    }
}
