<?php

declare(strict_types=1);

namespace App\Support\Statistics;

use App\Domain\Content\ContentType;

/**
 * Okunma sayılan içerik: tür + kimlik.
 */
final readonly class PageViewSubject
{
    public function __construct(
        public ContentType $type,
        public int $id,
    ) {}
}
