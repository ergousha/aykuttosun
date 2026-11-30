<?php

declare(strict_types=1);

namespace App\Domain\WorkQueue;

use Carbon\CarbonImmutable;
use Collator;

/**
 * GitHub iş kuyruğunun belirli bir andaki anlık görüntüsü (önbellekli, bayat veya erişilemez olabilir).
 */
final readonly class WorkQueueSnapshot
{
    /**
     * @param  list<WorkQueueIssue>  $issues
     */
    public function __construct(
        public array $issues,
        public ?CarbonImmutable $fetchedAt,
        public bool $available = true,
        public bool $stale = false,
        public ?string $warning = null,
    ) {}

    public static function unavailable(string $warning): self
    {
        return new self(
            issues: [],
            fetchedAt: null,
            available: false,
            stale: false,
            warning: $warning,
        );
    }

    public static function disabled(): self
    {
        return new self(
            issues: [],
            fetchedAt: null,
            available: false,
            stale: false,
        );
    }

    public function stats(): WorkQueueStats
    {
        return WorkQueueStats::fromIssues($this->issues);
    }

    /**
     * @return list<WorkQueueIssue>
     */
    public function filter(WorkQueueIssueState $state, ?string $label = null, ?string $search = null): array
    {
        $labelNeedle = $label !== null ? trim($label) : '';
        $searchNeedle = $search !== null ? trim($search) : '';
        $filtered = [];

        foreach ($this->issues as $issue) {
            if ($state !== WorkQueueIssueState::All && $issue->state !== $state) {
                continue;
            }

            if ($labelNeedle !== '' && ! $issue->hasLabel($labelNeedle)) {
                continue;
            }

            if ($searchNeedle !== '' && ! $issue->matchesSearch($searchNeedle)) {
                continue;
            }

            $filtered[] = $issue;
        }

        return $filtered;
    }

    /**
     * Kayıtlarda geçen tüm etiketleri Türkçe adlarına göre sıralı select seçenekleri olarak döndürür.
     *
     * @return array<string, string>
     */
    public function labelOptions(): array
    {
        $options = [];

        foreach ($this->issues as $issue) {
            foreach ($issue->labels as $label) {
                $options[$label->name] = $label->translatedName();
            }
        }

        if ($options === []) {
            return [];
        }

        $collator = new Collator('tr_TR');
        uasort($options, static fn (string $a, string $b): int => (int) $collator->compare($a, $b));

        return $options;
    }

    public function findByNumber(int $number): ?WorkQueueIssue
    {
        foreach ($this->issues as $issue) {
            if ($issue->number === $number) {
                return $issue;
            }
        }

        return null;
    }
}
