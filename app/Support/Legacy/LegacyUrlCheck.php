<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Legacy\LegacyUrl;

/**
 * Bir eski adresin denetim sonucu (LegacyUrlChecker).
 */
final readonly class LegacyUrlCheck
{
    private function __construct(
        public LegacyUrl $url,
        public bool $ok,
        public bool $pending,
        public string $outcome,
        public ?string $problem,
    ) {}

    public static function passed(LegacyUrl $url, string $outcome): self
    {
        return new self($url, true, false, $outcome, null);
    }

    public static function failed(LegacyUrl $url, string $outcome, string $problem): self
    {
        return new self($url, false, false, $outcome, $problem);
    }

    public static function pending(LegacyUrl $url, string $outcome, string $reason): self
    {
        return new self($url, true, true, $outcome, $reason);
    }
}
