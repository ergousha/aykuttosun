<?php

declare(strict_types=1);

namespace App\Support\Kulliyat;

use App\Domain\Kulliyat\KulliyatCatalog;
use App\Models\Book;
use App\Models\BookSeries;
use Illuminate\Contracts\View\View;

/**
 * Külliyat görünümlerini kurar (ziyaretçi denetleyicileri ve önizleme aynı görünümleri kullanır): /kitaplar
 * (veya tek serinin önizlemesi) ve risale okuyucusu.
 */
final readonly class KulliyatPages
{
    public function __construct(
        private KulliyatCatalog $catalog,
        private KulliyatMeta $meta,
    ) {}

    public function shelves(?BookSeries $only = null, bool $preview = false): View
    {
        $shelves = $this->catalog->shelves($only?->id, includeHidden: $only instanceof BookSeries);

        return view('site.kulliyat.index', [
            'meta' => $this->meta->index($shelves, $preview),
            'shelves' => $shelves,
        ]);
    }

    public function reader(Book $book, bool $preview = false): View
    {
        return view('site.kulliyat.risale', [
            'meta' => $this->meta->book($book, $preview),
            'book' => $book,
            'neighbours' => $this->catalog->neighbours($book),
        ]);
    }
}
