<?php

declare(strict_types=1);

namespace App\Domain\Events;

/**
 * CapacityGuard'ın bir başvuru için sonucu.
 */
enum ApprovalOutcome: string
{
    /** Yer vardı; Onaylandı. */
    case Approved = 'approved';

    /** Kontenjan doluydu; Yedek Liste. */
    case Waitlisted = 'waitlisted';

    /** Zaten onaylıydı (ya da zaten yedekteydi ve hâlâ yer yok); değişiklik yok. */
    case Unchanged = 'unchanged';
}
