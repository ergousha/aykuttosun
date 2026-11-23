<?php

declare(strict_types=1);

use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/*
| TG-ARC-01: zamanlanmış işler süreç başlatmaz (Schedule::command/exec yasak).
| TG-ARC-02: kuyruk cron ile queue:work --stop-when-empty --max-time=50 olarak işlenir.
*/

function scheduledEvents(): array
{
    return app(Schedule::class)->events();
}

function queueWorkEvent(): CallbackEvent
{
    $event = collect(scheduledEvents())->first(fn (Event $event): bool => $event->description === 'queue-work');

    expect($event)->toBeInstanceOf(CallbackEvent::class);

    return $event;
}

final class ScheduleTestJob implements ShouldQueue
{
    use Queueable;

    public function handle(): void
    {
        Cache::put('schedule-test-job', 'çalıştı');
    }
}

test('tüm zamanlanmış işler süreç başlatmayan callback olaylarıdır', function (): void {
    $events = scheduledEvents();

    expect($events)->not->toBeEmpty();

    foreach ($events as $event) {
        expect($event)->toBeInstanceOf(CallbackEvent::class)
            ->and($event->command)->toBeNull();
    }
})->group('TG-ARC-01', 'TG-ARC-02');

test('kuyruk her dakika, çakışmadan ve süre sınırıyla işlenir', function (): void {
    $event = queueWorkEvent();

    expect($event->getExpression())->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->expiresAt)->toBe(5);
})->group('TG-ARC-02');

test('zamanlanmış kuyruk işi veritabanı kuyruğunu boşaltır', function (): void {
    config(['queue.default' => 'database']);

    dispatch(new ScheduleTestJob);

    expect(DB::table('jobs')->count())->toBe(1);

    queueWorkEvent()->run(app());

    expect(DB::table('jobs')->count())->toBe(0)
        ->and(DB::table('failed_jobs')->count())->toBe(0)
        ->and(Cache::get('schedule-test-job'))->toBe('çalıştı');
})->group('TG-ARC-02');
