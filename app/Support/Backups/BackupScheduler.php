<?php

declare(strict_types=1);

namespace App\Support\Backups;

use App\Domain\Backups\BackupPolicy;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Zamanlayıcının yedek adımı (routes/console.php, "backup"; her dakika). Süren yedek varsa onu ilerletir; yoksa
 * İstanbul saatiyle 03:00'ten sonra o günün zamanlanmış yedeğini başlatır (günde bir deneme). Adım, bu
 * `schedule:run` sürecinin başlangıcından en çok PROCESS_BUDGET saniye sonrasına kadar sürer (önceki işler,
 * ör. kuyruk, süreyi kullandıysa daha kısa); MIN_STEP saniyeden az kaldıysa bu dakika atlanır (docs/kararlar.md K-D3-04).
 */
final readonly class BackupScheduler
{
    /** schedule:run sürecinin başından itibaren yedeğe ayrılabilecek son an (saniye). */
    public const int PROCESS_BUDGET = 45;

    public const int MIN_STEP = 5;

    public function __construct(
        private BackupRunner $runner,
        private BackupStore $store,
    ) {}

    public function tick(?CarbonInterface $now = null, ?float $processStartedAt = null): ?BackupRun
    {
        $deadline = self::deadline($processStartedAt);

        if ($deadline - microtime(true) < self::MIN_STEP) {
            return null;
        }

        if (! $this->runner->active() instanceof BackupRun) {
            $now = CarbonImmutable::instance($now ?? CarbonImmutable::now());
            $lastDay = $this->store->state()['last_scheduled_day'] ?? null;

            if (! BackupPolicy::isScheduledRunDue($now, is_string($lastDay) ? $lastDay : null)) {
                return null;
            }

            $this->runner->start(BackupRun::TRIGGER_SCHEDULED, now: $now);
        }

        return $this->runner->step($deadline);
    }

    public static function deadline(?float $processStartedAt = null): float
    {
        $started = $processStartedAt ?? (defined('LARAVEL_START') ? (float) constant('LARAVEL_START') : microtime(true));

        return $started + self::PROCESS_BUDGET;
    }
}
