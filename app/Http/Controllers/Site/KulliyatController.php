<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Kulliyat\KulliyatCatalog;
use App\Http\Controllers\Controller;
use App\Models\Book;
use App\Support\Kulliyat\KulliyatPages;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;

/**
 * Külliyat ziyaretçi sayfaları (İG §4.5, §7): /kitaplar ve /kitaplar/{slug} (sekmeli seri görünümü, kapaklar,
 * "Yakında" serileri) ile /risale/{slug} okuyucusu (içindekiler, okuma araçları, önceki/sonraki, Sesli Dinle, PDF).
 */
final class KulliyatController extends Controller
{
    public function __construct(
        private readonly KulliyatCatalog $catalog,
        private readonly KulliyatPages $pages,
    ) {}

    public function index(?string $slug = null): View|RedirectResponse
    {
        return $this->pages->shelves(slug: $slug);
    }

    public function show(string $slug): View
    {
        $book = $this->catalog->visibleBook($slug);

        abort_unless($book instanceof Book, 404);

        return $this->pages->reader($book);
    }
}
