<?php

declare(strict_types=1);

namespace App\Support\Statistics;

use App\Domain\Content\ContentType;

/**
 * İstatistik ekranında bir içeriğin dönem toplamı.
 */
final readonly class StatsRow
{
    public function __construct(
        public ContentType $type,
        public int $id,
        public string $title,
        public int $views,
        public int $listens,
        public int $likes = 0,
        public bool $trashed = false,
        public bool $missing = false,
    ) {}

    public function key(): string
    {
        return $this->type->value.':'.$this->id;
    }
}
