<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

/**
 * Zengin metin gövdesine gömülen bir medya görselinin çizim ve önizleme bilgisi.
 */
final readonly class BlockImage
{
    public function __construct(
        public string $url,
        public string $alt = '',
        public string $webpSrcset = '',
        public ?int $width = null,
        public ?int $height = null,
        public string $label = '',
        public ?string $thumbnailUrl = null,
    ) {}

    public function previewUrl(): string
    {
        return $this->thumbnailUrl ?? $this->url;
    }
}
