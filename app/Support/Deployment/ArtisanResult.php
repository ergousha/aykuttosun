<?php

declare(strict_types=1);

namespace App\Support\Deployment;

final readonly class ArtisanResult
{
    public function __construct(
        public int $exitCode,
        public string $output,
    ) {}

    public function successful(): bool
    {
        return $this->exitCode === 0;
    }
}
