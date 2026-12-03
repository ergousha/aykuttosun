<?php

declare(strict_types=1);

namespace App\Domain\Kulliyat;

use App\Models\Book;
use App\Models\BookSeries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Külliyat ziyaretçi sorguları (denetleyiciler sorgu yazmaz, K-AD-02). Ana sayfa vitrini (C1) ve arama (D3) da
 * kullanabilir:
 *
 *     app(KulliyatCatalog::class)->shelves()             // /kitaplar: görünür seriler + görünür eserleri
 *     app(KulliyatCatalog::class)->visibleBook('ihsan')  // /risale/{slug}
 *
 * Listelerde kapak ve PDF için `media.variants` önceden yüklenir (N+1 yok).
 */
final class KulliyatCatalog
{
    /**
     * Ziyaretçiye görünen külliyat serileri (sırasıyla, kitap yüklemeden — sekme çubuğu ve seri seçimi için).
     *
     * @return Collection<int, BookSeries>
     */
    public function visibleSeries(): Collection
    {
        return BookSeries::query()
            ->scopes(['visible', 'ordered'])
            ->get(['id', 'title', 'description', 'slug', 'sort_order']);
    }

    /**
     * Tek bir serinin görünür eserlerini kapak/PDF medyalarıyla yükler (N+1 yok).
     */
    public function loadVisibleBooks(BookSeries $series): BookSeries
    {
        $series->load(['visibleBooks' => static function (HasMany $books): void {
            $books->with('media.variants');
        }]);

        foreach ($series->visibleBooks as $book) {
            $book->setRelation('series', $series);
        }

        return $series;
    }

    /**
     * Görünür seriler (sırasıyla) ve her birinin görünür eserleri; eseri olmayan seri "Yakında"dır.
     *
     * @return Collection<int, BookSeries>
     */
    public function shelves(?int $onlySeriesId = null, bool $includeHidden = false): Collection
    {
        $shelves = BookSeries::query()
            ->when(! $includeHidden, static fn (Builder $query): Builder => $query->scopes(['visible']))
            ->when($onlySeriesId !== null, static fn (Builder $query): Builder => $query->whereKey($onlySeriesId))
            ->scopes(['ordered'])
            ->with(['visibleBooks' => static function (HasMany $books): void {
                $books->with('media.variants');
            }])
            ->get();

        // Kart alt yazısı ve kapak metni seri adını kullanır; ek sorgu olmasın.
        foreach ($shelves as $series) {
            foreach ($series->visibleBooks as $book) {
                $book->setRelation('series', $series);
            }
        }

        return $shelves;
    }

    /**
     * Ana sayfanın "İrfan Risaleleri" bölümü: rafların sırasıyla ilk $limit görünür eser (seri ve medya yüklü).
     *
     * @return list<Book>
     */
    public function featuredBooks(int $limit): array
    {
        return array_slice($this->shelves()->flatMap(static fn (BookSeries $series): array => $series->visibleBooks->all())->all(), 0, $limit);
    }

    /**
     * Ziyaretçiye görünen eser (yayında, serisi yayında); okuyucu için seri ve medya yüklü.
     */
    public function visibleBook(string $slug): ?Book
    {
        return Book::query()->visible()->where('slug', $slug)->with(['series', 'media.variants'])->first();
    }

    /**
     * Önizleme: taslak/zamanlanmış/arşiv eser de (çöp kutusundaki hariç).
     */
    public function previewBook(int $id): ?Book
    {
        return Book::query()->whereKey($id)->with(['series', 'media.variants'])->first();
    }

    public function previewSeries(int $id): ?BookSeries
    {
        return BookSeries::query()->whereKey($id)->first();
    }

    /**
     * Seri içindeki önceki ve sonraki görünür eser (okuyucu sayfası altındaki geçiş).
     *
     * @return array{previous: Book|null, next: Book|null}
     */
    public function neighbours(Book $book): array
    {
        /** @var list<Book> $siblings */
        $siblings = Book::query()->visible()
            ->where('series_id', $book->series_id)
            ->inReadingOrder()
            ->get(['id', 'series_id', 'series_number', 'title', 'slug', 'sort_order'])
            ->all();

        $ids = array_map(static fn (Book $sibling): int => $sibling->id, $siblings);
        $position = array_search($book->id, $ids, true);

        if ($position === false) {
            // Önizlenen (görünmeyen) eser: okuma sırasındaki yerine göre komşular.
            $position = count(array_filter($siblings, static fn (Book $sibling): bool => [$sibling->sort_order, $sibling->series_number, $sibling->id] < [$book->sort_order, $book->series_number, $book->id]));

            return ['previous' => $siblings[$position - 1] ?? null, 'next' => $siblings[$position] ?? null];
        }

        return ['previous' => $siblings[$position - 1] ?? null, 'next' => $siblings[$position + 1] ?? null];
    }
}
