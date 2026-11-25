<?php

declare(strict_types=1);

namespace App\Support\Backups;

use Carbon\CarbonImmutable;

/**
 * Tamamlanmış bir yedek (app-data/backups/<ad>.tar + <ad>.json).
 */
final readonly class BackupInfo
{
    /**
     * @param  array<string, int>  $tables  tablo → satır sayısı
     */
    public function __construct(
        public string $name,
        public string $path,
        public CarbonImmutable $createdAt,
        public ?CarbonImmutable $finishedAt,
        public int $size,
        public int $databaseBytes,
        public array $tables,
        public int $mediaCount,
        public int $mediaBytes,
        public string $trigger,
        public ?string $createdBy,
        public ?CarbonImmutable $downloadedAt,
        public ?string $downloadedBy,
    ) {}

    public function fileName(): string
    {
        return basename($this->path);
    }

    public function triggerLabel(): string
    {
        return $this->trigger === BackupRun::TRIGGER_MANUAL ? 'Elle' : 'Günlük';
    }

    public function rowCount(): int
    {
        return array_sum($this->tables);
    }
}
