<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

/**
 * Günün bir parçası için seçilen kaydın kimliği ve kaynağı.
 */
final readonly class WisdomPick
{
    public function __construct(
        public int $id,
        public WisdomOrigin $origin,
    ) {}
}
