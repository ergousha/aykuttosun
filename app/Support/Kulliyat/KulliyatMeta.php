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
     * /kitaplar ve /kitaplar/{slug}: "Kitaplar: İrfan Risaleleri | Aykut Tosun"; eserli seride BookSeries düğümü.
     */
    public function index(?BookSeries $series, bool $isDefault = true, bool $preview = false): PageMeta
    {
        $canonicalPath = $series instanceof BookSeries && ! $isDefault
            ? '/kitaplar/'.$series->slug
            : '/kitaplar';
        $books = $series instanceof BookSeries ? $series->visibleBooks : Collection::make();
        $hasBooks = $books->isNotEmpty();

        $graph = [];

        if ($series instanceof BookSeries && $hasBooks) {
            $graph[] = [
                '@type' => 'BookSeries',
                'name' => $series->title,
                'alternateName' => BookSeries::COLLECTION_NAME,
                'author' => $this->structuredData->author(),
                'inLanguage' => 'tr-TR',
                'url' => $this->shell->canonicalUrl($canonicalPath),
                'hasPart' => array_map(fn (Book $book): array => [
                    '@type' => 'Book',
                    'name' => $book->title,
                    'url' => $this->shell->canonicalUrl('/risale/'.$book->slug),
                ], $books->all()),
            ];
        }

        $breadcrumbs = $series instanceof BookSeries && ! $isDefault
            ? [['Kitaplar', '/kitaplar'], [$series->title, $canonicalPath]]
            : [['Kitaplar', '/kitaplar']];

        $title = $series instanceof BookSeries ? 'Kitaplar: '.$series->title : 'Kitaplar';
        $description = $this->seriesDescription($series, $books);

        return new PageMeta(
            title: $title,
            description: $description,
            canonicalPath: $canonicalPath,
            noindex: $preview,
            jsonLd: [...$graph, $this->structuredData->breadcrumbs($breadcrumbs)],
        );
    }

    /**
     * @param  Collection<int, Book>  $books
     */
    private function seriesDescription(?BookSeries $series, Collection $books): string
    {
        if (! $series instanceof BookSeries) {
            return BookSeries::COLLECTION_NAME.'. Sitede okuyun veya PDF olarak indirin.';
        }

        if ($books->isNotEmpty()) {
            $bookTitles = $books->pluck('title')->implode(', ');

            return BookSeries::COLLECTION_NAME.' – '.$series->title.': '.$bookTitles.'. Sitede okuyun veya PDF olarak indirin.';
        }

        $summary = trim((string) $series->description);

        return $summary !== ''
            ? BookSeries::COLLECTION_NAME.' – '.$series->title.': '.$summary
            : BookSeries::COLLECTION_NAME.' – '.$series->title.'. Sitede okuyun veya PDF olarak indirin.';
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
