<?php

declare(strict_types=1);

namespace App\Domain\WorkQueue;

/**
 * İş kuyruğu sekme ve kayıt durumları.
 */
enum WorkQueueIssueState: string
{
    case Open = 'open';
    case Closed = 'closed';
    case All = 'all';

    public function label(): string
    {
        return match ($this) {
            self::Open => 'Açık',
            self::Closed => 'Kapalı',
            self::All => 'Tümü',
        };
    }

    public static function fromFilter(?string $value): self
    {
        return self::tryFrom((string) $value) ?? self::Open;
    }
}
