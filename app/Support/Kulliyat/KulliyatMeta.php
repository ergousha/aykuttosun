<?php

declare(strict_types=1);

namespace App\Support\Kulliyat;

use App\Domain\Media\MediaRole;
use App\Models\Book;
use App\Models\BookSeries;
use App\Support\Site\PageMeta;
use App\Support\Site\SiteShell;
use App\Support\Site\StructuredData;
use Illuminate\Support\Collection;

/**
 * Külliyat sayfalarının <head> bilgileri ve JSON-LD'si (eski tools/build.js: /kitaplar BookSeries, /risale/<ad>
 * Book). Başlık ve açıklama biçimleri eski sayfalarla aynıdır.
 */
final readonly class KulliyatMeta
{
    public const string PUBLISHER_NAME = 'Tefekkür Denizi İrfan Okulu';

    public const string PUBLISHER_URL = 'https://www.tefekkurdenizi.com/';

    public function __construct(
        private SiteShell $shell,
        private StructuredData $structuredData,
    ) {}

    /**
     * /kitaplar: "Kitaplar: İrfan Risaleleri | Aykut Tosun"; her eserli seri bir BookSeries düğümü.
     *
     * @param  iterable<BookSeries>  $shelves
     */
    public function index(iterable $shelves, bool $preview = false): PageMeta
    {
        $withBooks = Collection::make($shelves)->filter(static fn (BookSeries $series): bool => $series->visibleBooks->isNotEmpty())->values();
        $seriesTitles = $withBooks->map(static fn (BookSeries $series): string => $series->title)->implode(', ');
        $bookTitles = $withBooks->flatMap(static fn (BookSeries $series): Collection => $series->visibleBooks->pluck('title'))->implode(', ');

        $graph = $withBooks->map(fn (BookSeries $series): array => [
            '@type' => 'BookSeries',
            'name' => $series->title,
            'alternateName' => BookSeries::COLLECTION_NAME,
            'author' => $this->structuredData->author(),
            'inLanguage' => 'tr-TR',
            'url' => $this->shell->canonicalUrl('/kitaplar'),
            'hasPart' => $series->visibleBooks->map(fn (Book $book): array => [
                '@type' => 'Book',
                'name' => $book->title,
                'url' => $this->shell->canonicalUrl('/risale/'.$book->slug),
            ])->values()->all(),
        ])->values()->all();

        return new PageMeta(
            title: 'Kitaplar'.($seriesTitles === '' ? '' : ': '.$seriesTitles),
            description: BookSeries::COLLECTION_NAME.($seriesTitles === '' ? '.' : ' – '.$seriesTitles.': '.$bookTitles.'.').' Sitede okuyun veya PDF olarak indirin.',
            canonicalPath: '/kitaplar',
            noindex: $preview,
            jsonLd: [...$graph, $this->structuredData->breadcrumbs([['Kitaplar', '/kitaplar']])],
        );
    }

    /**
     * /risale/{slug}: "İhsan: Allah'ı Görüyormuşçasına Yaşamak – İrfan Risaleleri 3 | Aykut Tosun".
     */
    public function book(Book $book, bool $preview = false): PageMeta
    {
        $path = '/risale/'.$book->slug;
        $cover = $book->firstMedia(MediaRole::Cover)?->url();
        $pdf = $book->firstMedia(MediaRole::Pdf)?->url();
        $subtitle = trim((string) $book->subtitle);

        $node = array_filter([
            '@type' => 'Book',
            '@id' => $this->shell->canonicalUrl($path).'#book',
            'name' => $book->title,
            'alternativeHeadline' => $subtitle === '' ? null : $subtitle,
            'author' => $this->structuredData->author(),
            'inLanguage' => 'tr-TR',
            'bookFormat' => 'https://schema.org/EBook',
            'image' => $cover === null ? null : $this->shell->absoluteUrl($cover),
            'url' => $this->shell->canonicalUrl($path),
            'wordCount' => $book->wordCount(),
            'isPartOf' => ['@type' => 'BookSeries', 'name' => (string) $book->series?->title, 'alternateName' => BookSeries::COLLECTION_NAME],
            'position' => $book->series_number,
            'publisher' => ['@type' => 'EducationalOrganization', 'name' => self::PUBLISHER_NAME, 'url' => self::PUBLISHER_URL],
            'workExample' => $pdf === null ? null : [
                '@type' => 'Book',
                'bookFormat' => 'https://schema.org/EBook',
                'encodingFormat' => 'application/pdf',
                'url' => $this->shell->absoluteUrl($pdf),
            ],
        ], static fn (mixed $value): bool => $value !== null);

        return new PageMeta(
            title: $book->title.($subtitle === '' ? '' : ': '.$subtitle).' – '.$book->seriesShortLabel(),
            description: $book->metaDescription(),
            canonicalPath: $path,
            ogType: 'book',
            image: $cover,
            noindex: $preview,
            jsonLd: [$node, $this->structuredData->breadcrumbs([['Kitaplar', '/kitaplar'], [$book->title, $path]])],
        );
    }
}
