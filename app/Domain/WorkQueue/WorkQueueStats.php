<?php

declare(strict_types=1);

namespace App\Domain\WorkQueue;

/**
 * İş kuyruğu özet istatistikleri: açık iş sayısı, kapalı iş sayısı ve kapatılan işlerin ortalama kapanma süresi.
 */
final readonly class WorkQueueStats
{
    public function __construct(
        public int $openCount,
        public int $closedCount,
        public ?int $averageCloseSeconds,
    ) {}

    public function totalCount(): int
    {
        return $this->openCount + $this->closedCount;
    }

    public function formattedAverageCloseDuration(): string
    {
        return WorkQueueDuration::format($this->averageCloseSeconds) ?? '—';
    }

    /**
     * @param  list<WorkQueueIssue>  $issues
     */
    public static function fromIssues(array $issues): self
    {
        $open = 0;
        $closed = 0;
        $durationSum = 0;
        $durationCount = 0;

        foreach ($issues as $issue) {
            if ($issue->isOpen()) {
                $open++;

                continue;
            }

            $closed++;
            $seconds = $issue->durationSeconds();

            if ($seconds !== null) {
                $durationSum += $seconds;
                $durationCount++;
            }
        }

        $average = $durationCount > 0 ? (int) round($durationSum / $durationCount) : null;

        return new self(
            openCount: $open,
            closedCount: $closed,
            averageCloseSeconds: $average,
        );
    }
}
