<?php

declare(strict_types=1);

namespace App\Domain\Pdf;

/**
 * PDF'ten okunan tek bir satır. Konum ve yazı boyutu PDF birimindedir (y yukarı doğru artar); okunamadıysa
 * null kalır ve taslak yalnızca metin kurallarıyla kurulur.
 */
final readonly class PdfLine
{
    public function __construct(
        public string $text,
        public int $page = 1,
        public ?float $x = null,
        public ?float $y = null,
        public ?float $size = null,
    ) {}

    public function withText(string $text): self
    {
        return new self($text, $this->page, $this->x, $this->y, $this->size);
    }

    public function hasGeometry(): bool
    {
        return $this->x !== null && $this->y !== null && $this->size !== null && $this->size > 0;
    }
}
