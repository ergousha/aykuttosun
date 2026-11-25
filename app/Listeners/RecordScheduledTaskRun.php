<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Support\Operations\ScheduledTaskRuns;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskStarting;

/**
 * Zamanlanmış işlerin son çalışmasını kaydeder (özet ekranı, TG-APP-05; docs/kararlar.md K-D3-06). Laravel olay
 * keşfiyle bağlanır (app/Listeners). Yalnızca adlandırılmış işler (Schedule::call(...)->name('…')).
 */
final readonly class RecordScheduledTaskRun
{
    public function __construct(private ScheduledTaskRuns $runs) {}

    public function handleStarting(ScheduledTaskStarting $event): void
    {
        $name = $event->task->description;

        if (is_string($name) && $name !== '') {
            $this->runs->started($name);
        }
    }

    public function handleFinished(ScheduledTaskFinished $event): void
    {
        $name = $event->task->description;

        if (is_string($name) && $name !== '') {
            $this->runs->succeeded($name, $event->runtime);
        }
    }

    public function handleFailed(ScheduledTaskFailed $event): void
    {
        $name = $event->task->description;

        if (is_string($name) && $name !== '') {
            $this->runs->failed($name, $event->exception);
        }
    }
}
