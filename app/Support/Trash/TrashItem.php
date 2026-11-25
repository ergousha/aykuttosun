<?php

declare(strict_types=1);

namespace App\Support\Trash;

use Carbon\CarbonImmutable;

/**
 * Çöp kutusundaki bir kayıt (yönetim ekranının satırı).
 */
final readonly class TrashItem
{
    public function __construct(
        public TrashType $type,
        public int $id,
        public string $title,
        public CarbonImmutable $deletedAt,
        public CarbonImmutable $purgeAt,
    ) {}

    public function key(): string
    {
        return $this->type->key.':'.$this->id;
    }
}
