<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\ApprovalOutcome;

/**
 * CapacityGuard::approveMany() sonucu: başvuru kimliği → sonuç. Panel bildirimi için sayılar:
 * "3 başvuru onaylandı, 1 başvuru yedek listeye alındı (kontenjan dolu)".
 */
final readonly class ApprovalSummary
{
    /**
     * @param  array<int, ApprovalOutcome>  $outcomes
     */
    public function __construct(public array $outcomes) {}

    public function outcomeFor(int $registrationId): ?ApprovalOutcome
    {
        return $this->outcomes[$registrationId] ?? null;
    }

    public function approved(): int
    {
        return $this->count(ApprovalOutcome::Approved);
    }

    public function waitlisted(): int
    {
        return $this->count(ApprovalOutcome::Waitlisted);
    }

    public function unchanged(): int
    {
        return $this->count(ApprovalOutcome::Unchanged);
    }

    /**
     * @return list<int>
     */
    public function idsWith(ApprovalOutcome $outcome): array
    {
        return array_keys(array_filter($this->outcomes, static fn (ApprovalOutcome $value): bool => $value === $outcome));
    }

    private function count(ApprovalOutcome $outcome): int
    {
        return count($this->idsWith($outcome));
    }
}
