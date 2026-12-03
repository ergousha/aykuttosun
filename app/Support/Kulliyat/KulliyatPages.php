<?php

declare(strict_types=1);

namespace App\Support\Kulliyat;

use App\Domain\Kulliyat\KulliyatCatalog;
use App\Models\Book;
use App\Models\BookSeries;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\RedirectResponse;

/**
 * Külliyat görünümlerini kurar (ziyaretçi denetleyicileri ve önizleme aynı görünümleri kullanır): /kitaplar,
 * /kitaplar/{slug} (sekmeli seri görünümü), seri önizlemesi ve risale okuyucusu.
 */
final readonly class KulliyatPages
{
    public function __construct(
        private KulliyatCatalog $catalog,
        private KulliyatMeta $meta,
    ) {}

    public function shelves(?string $slug = null): View|RedirectResponse
    {
        $tabs = $this->catalog->visibleSeries();
        $defaultSeries = $tabs->first();

        if ($slug === null) {
            return $this->renderSeries($tabs, $defaultSeries, $defaultSeries, preview: false);
        }

        $active = $tabs->firstWhere('slug', $slug);

        abort_unless($active instanceof BookSeries, 404);

        if ($defaultSeries instanceof BookSeries && $active->is($defaultSeries)) {
            return redirect('/kitaplar', 301);
        }

        return $this->renderSeries($tabs, $active, $defaultSeries, preview: false);
    }

    public function previewSeries(BookSeries $series): View
    {
        $tabs = $this->catalog->visibleSeries();

        if (! $tabs->contains(static fn (BookSeries $tab): bool => $tab->is($series))) {
            $tabs = $tabs->push($series)->sort(static fn (BookSeries $left, BookSeries $right): int => [$left->sort_order, $left->id] <=> [$right->sort_order, $right->id])->values();
        }

        return $this->renderSeries($tabs, $series, $tabs->first(), preview: true);
    }

    public function reader(Book $book, bool $preview = false): View
    {
        return view('site.kulliyat.risale', [
            'meta' => $this->meta->book($book, $preview),
            'book' => $book,
            'neighbours' => $this->catalog->neighbours($book),
        ]);
    }

    /**
     * @param  Collection<int, BookSeries>  $tabs
     */
    private function renderSeries(Collection $tabs, ?BookSeries $active, ?BookSeries $defaultSeries, bool $preview): View
    {
        if ($active instanceof BookSeries) {
            $this->catalog->loadVisibleBooks($active);
        }

        $isDefault = ! $active instanceof BookSeries || ($defaultSeries instanceof BookSeries && $active->is($defaultSeries));
        $crumbs = $active instanceof BookSeries && ! $isDefault
            ? [['Ana Sayfa', '/'], ['Kitaplar', '/kitaplar'], [$active->title, null]]
            : [['Ana Sayfa', '/'], ['Kitaplar', null]];

        return view('site.kulliyat.index', [
            'meta' => $this->meta->index($active, $isDefault, $preview),
            'tabs' => $tabs,
            'active' => $active,
            'defaultSeries' => $defaultSeries,
            'crumbs' => $crumbs,
        ]);
    }
}
