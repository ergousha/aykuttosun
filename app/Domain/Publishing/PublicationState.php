<?php

declare(strict_types=1);

namespace App\Domain\Publishing;

use DateTimeImmutable;

/**
 * Bir geçişin sonucu: kaydedilecek durum ve yayın tarihi (UTC).
 */
final readonly class PublicationState
{
    public function __construct(
        public ContentStatus $status,
        public ?DateTimeImmutable $publishedAt,
    ) {}
}
