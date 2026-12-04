<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\EventSettings;
use App\Domain\Settings\Settings;
use App\Models\EmailDelivery;
use App\Models\Event;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Yaklaşan Tevhidhâne etkinlikleri için zamanlanmış hatırlatma e-postalarını kuyruğa alır (#65).
 * routes/console.php'de Schedule::call() ile çalıştırılır (TG-ARC-01, TG-ARC-02).
 */
final readonly class EventReminderScheduler
{
    public function __construct(
        private Settings $settings,
        private EventEmailDispatcher $dispatcher,
    ) {}

    public function dispatchDue(?DateTimeInterface $now = null): int
    {
        $minutes = max(0, $this->settings->int(EventSettings::REMINDER_MINUTES, EventSettings::DEFAULT_REMINDER_MINUTES));

        if ($minutes === 0) {
            return 0;
        }

        $nowUtc = CarbonImmutable::instance($now ?? Carbon::now())->utc();
        $horizon = $nowUtc->addMinutes($minutes);

        $events = Event::query()
            ->visible()
            ->tevhidhane()
            ->whereNull('cancelled_at')
            ->where('starts_at', '>', $nowUtc)
            ->where('starts_at', '<=', $horizon)
            ->orderBy('starts_at')
            ->get();

        $queued = 0;

        foreach ($events as $event) {
            $registrations = $event->registrations()
                ->with('member')
                ->approved()
                ->whereNull('anonymized_at')
                ->orderBy('id')
                ->get();

            foreach ($registrations as $registration) {
                if ($this->dispatcher->queueReminder($registration) instanceof EmailDelivery) {
                    $queued++;
                }
            }
        }

        return $queued;
    }
}
