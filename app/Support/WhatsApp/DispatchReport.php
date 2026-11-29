<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Domain\WhatsApp\SkipReason;

/**
 * Bir emrin kuyruğa verilme sonucu: kuyruğa alınan kişi sayısı ve atlananların nedenleri.
 */
final readonly class DispatchReport
{
    /**
     * @param  array<string, int>  $skipped  SkipReason değeri → kişi
     */
    public function __construct(
        public int $queued,
        public array $skipped,
    ) {}

    public function skippedTotal(): int
    {
        return array_sum($this->skipped);
    }

    public function skippedFor(SkipReason $reason): int
    {
        return $this->skipped[$reason->value] ?? 0;
    }

    /**
     * "3 kişiye gönderim kuyruğa alındı. Atlanan: 1 kişi açık rızası yok."
     */
    public function summary(): string
    {
        $text = $this->queued === 0 ? 'Kuyruğa alınan mesaj yok.' : $this->queued.' kişiye gönderim kuyruğa alındı.';

        if ($this->skippedTotal() > 0) {
            $text .= ' Atlanan: '.SkipReason::describe($this->skipped).'.';
        }

        return $text;
    }
}
