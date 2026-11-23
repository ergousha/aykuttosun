<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

final readonly class TocEntry
{
    public function __construct(
        public string $id,
        public string $text,
        public int $blockIndex,
    ) {}
}
