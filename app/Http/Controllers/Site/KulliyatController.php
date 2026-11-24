<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Kulliyat\KulliyatCatalog;
use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Support\Kulliyat\KulliyatPages;
use Illuminate\Contracts\View\View;

/**
 * Külliyat ziyaretçi sayfaları (İG §4.5, §7): /kitaplar (seriler, kapaklar, "Yakında" serileri) ve
 * /risale/{slug} okuyucusu (içindekiler, okuma araçları, önceki/sonraki, Sesli Dinle, PDF). Eski görünüm:
 * origin/legacy assets/app.js P.kitaplar() ve P.risale().
 */
final class KulliyatController extends Controller
{
    public function __construct(
        private readonly KulliyatCatalog $catalog,
        private readonly KulliyatPages $pages,
    ) {}

    public function index(): View
    {
        return $this->pages->shelves();
    }

    public function show(string $slug): View
    {
        $book = $this->catalog->visibleBook($slug);

        abort_unless($book instanceof Book, 404);

        return $this->pages->reader($book);
    }
}
