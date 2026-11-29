<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

/**
 * Bir webhook isteğinin işlenme sayıları (applied, stale, unmatched, ignored, duplicate).
 */
final readonly class WebhookResult
{
    /**
     * @param  array<string, int>  $counts
     */
    public function __construct(public array $counts) {}

    public function count(string $outcome): int
    {
        return $this->counts[$outcome] ?? 0;
    }
}
