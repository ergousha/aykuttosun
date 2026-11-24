<?php

declare(strict_types=1);

namespace App\Domain\Pdf;

/**
 * PdfTextExtractor çıktısı: sayfa sayfa satırlar ve belge bilgisindeki başlık.
 */
final readonly class PdfText
{
    /**
     * @param  list<list<PdfLine>>  $pages
     */
    public function __construct(
        public array $pages,
        public int $pageCount,
        public ?string $title = null,
        public bool $truncated = false,
    ) {}
}
