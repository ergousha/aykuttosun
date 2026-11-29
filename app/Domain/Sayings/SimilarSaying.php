<?php

declare(strict_types=1);

namespace App\Domain\Sayings;

/**
 * Mükerrer söz denetiminin bir bulgusu: var olan sözün kimliği, metni ve benzerlik oranı (0–1).
 */
final readonly class SimilarSaying
{
    public function __construct(
        public int $id,
        public string $text,
        public float $ratio,
        public bool $exact,
    ) {}

    public function percent(): int
    {
        return (int) floor($this->ratio * 100);
    }
}
