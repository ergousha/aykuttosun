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

    public function handle(ScheduledTaskStarting|ScheduledTaskFinished|ScheduledTaskFailed $event): void
    {
        $name = $event->task->description;

        if (! is_string($name) || $name === '') {
            return;
        }

        match (true) {
            $event instanceof ScheduledTaskStarting => $this->runs->started($name),
            $event instanceof ScheduledTaskFinished => $this->runs->succeeded($name, $event->runtime),
            $event instanceof ScheduledTaskFailed => $this->runs->failed($name, $event->exception),
        };
    }
}
