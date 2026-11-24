<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * FileInspector'ın kabul ettiği dosya: içerikten bulunan biçim ve başlıklardan okunan ölçüler.
 */
final readonly class InspectedFile
{
    public function __construct(
        public MediaFormat $format,
        public int $size,
        public ?int $width = null,
        public ?int $height = null,
        public ?AudioInfo $audio = null,
    ) {}

    public function type(): MediaType
    {
        return $this->format->type();
    }
}
