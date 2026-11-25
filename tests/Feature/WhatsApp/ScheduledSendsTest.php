<?php

declare(strict_types=1);

use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\SendAudience;
use App\Domain\WhatsApp\SendStatus;
use App\Domain\WhatsApp\TemplateType;
use App\Exceptions\SendingBlocked;
use App\Models\MessageDelivery;
use App\Models\WebhookEvent;
use App\Support\Backups\BackupStore;
use App\Support\WhatsApp\MessageDispatcher;
use App\Support\WhatsApp\ScheduledSends;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Tests\Support\WhatsApp\WhatsAppFixtures;

/*
| Zamanlanmış gönderim (TG-APP-17 "zamanlanmış gönderim dakikalık cron ile", İG §4.7.4; K-AD-01, K-D2-04):
| dakikada bir Schedule::call; alıcılar gönderim anında belirlenir; etkinlik saati değişirse gönderim kayar.
*/

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-02 12:00:00', 'UTC'));
    WhatsAppFixtures::configure();
    $this->event = WhatsAppFixtures::event(['starts_at' => Carbon::parse('2026-12-02 18:00:00', 'UTC'), 'ends_at' => Carbon::parse('2026-12-02 19:30:00', 'UTC')]);
    $this->template = WhatsAppFixtures::template();
    $this->dispatcher = app(MessageDispatcher::class);
    WhatsAppFixtures::acceptAll();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('zamanlanmış gönderim dakikalık zamanlayıcıda tanımlıdır (süreç başlatmaz, çakışmaz)', function (): void {
    $events = collect(app(Schedule::class)->events())->keyBy('description');

    expect($events['whatsapp-scheduled-sends'] ?? null)->toBeInstanceOf(CallbackEvent::class)
        ->and($events['whatsapp-scheduled-sends']->getExpression())->toBe('* * * * *')
        ->and($events['whatsapp-scheduled-sends']->withoutOverlapping)->toBeTrue()
        ->and($events['whatsapp-prune-webhooks'] ?? null)->toBeInstanceOf(CallbackEvent::class)
        ->and(array_search('whatsapp-scheduled-sends', array_keys($events->all()), true))
        ->toBeLessThan(array_search('queue-work', array_keys($events->all()), true));
})->group('TG-APP-17', 'TG-ARC-02');

test('etkinlikten 60 dakika önce: anı gelmeden gitmez, gelince o an onaylı olanlara gider', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    $send = $this->dispatcher->schedule($this->event, $this->template, offsetMinutes: 60);

    expect($send->status)->toBe(SendStatus::Scheduled)
        ->and($send->effectiveScheduledFor()?->toDateTimeString())->toBe('2026-12-02 17:00:00');

    WhatsAppFixtures::approved($this->event, 2);

    Carbon::setTestNow(Carbon::parse('2026-12-02 16:59:00', 'UTC'));
    expect(app(ScheduledSends::class)->dispatchDue())->toBe(0);
    Http::assertNothingSent();

    // İstanbul 20:00: schedule:run günün yedeğini de başlatır; yedek gerçek depoya değil testin geçici dizinine
    // yazılır (K-DD-03, TG-TST-10).
    $realBackups = glob(storage_path('backups').'/*') ?: [];
    Carbon::setTestNow(Carbon::parse('2026-12-02 17:00:00', 'UTC'));
    $this->artisan('schedule:run')->assertSuccessful();

    expect(glob(storage_path('backups').'/*') ?: [])->toBe($realBackups)
        ->and(config('backups.path'))->toStartWith(storage_path('framework/testing/yedekler-'))
        ->and(app(BackupStore::class)->root())->toBe(config('backups.path'));
    Http::assertSentCount(2);
    expect($send->refresh()->status)->toBe(SendStatus::Dispatched)
        ->and($send->queued_count)->toBe(2)
        ->and(MessageDelivery::query()->where('status', DeliveryStatus::Sent->value)->count())->toBe(2);

    // Bir sonraki dakika aynı emir yeniden işlenmez.
    Carbon::setTestNow(Carbon::parse('2026-12-02 17:01:00', 'UTC'));
    expect(app(ScheduledSends::class)->dispatchDue())->toBe(0);
    Http::assertSentCount(2);
})->group('TG-APP-17', 'TG-DB-11', 'TG-TST-10');

test('etkinlik saati değişince etkinliğe bağlı gönderim de kayar', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    $send = $this->dispatcher->schedule($this->event, $this->template, offsetMinutes: 30);

    $this->event->update(['starts_at' => Carbon::parse('2026-12-02 20:00:00', 'UTC'), 'ends_at' => Carbon::parse('2026-12-02 21:00:00', 'UTC')]);

    Carbon::setTestNow(Carbon::parse('2026-12-02 17:30:00', 'UTC'));
    expect(app(ScheduledSends::class)->dispatchDue())->toBe(0);

    Carbon::setTestNow(Carbon::parse('2026-12-02 19:30:00', 'UTC'));
    expect(app(ScheduledSends::class)->dispatchDue())->toBe(1)
        ->and($send->refresh()->effectiveScheduledFor()?->toDateTimeString())->toBe('2026-12-02 19:30:00');
    Http::assertSentCount(1);
})->group('TG-APP-17');

test('belirli bir an; geçmiş an ve şablonsuz/uyumsuz durumlar zamanlanamaz', function (): void {
    $send = $this->dispatcher->schedule($this->event, $this->template, at: Carbon::parse('2026-12-02 15:00:00', 'UTC'), audience: SendAudience::Unsent);

    expect($send->scheduled_for?->toDateTimeString())->toBe('2026-12-02 15:00:00')
        ->and($send->offset_minutes)->toBeNull()
        ->and(fn () => $this->dispatcher->schedule($this->event, $this->template, at: Carbon::parse('2026-12-02 11:00:00', 'UTC')))->toThrow(SendingBlocked::class, 'geçmişte')
        ->and(fn () => $this->dispatcher->schedule($this->event, $this->template, offsetMinutes: 600))->toThrow(SendingBlocked::class, 'geçmişte')
        ->and(fn () => $this->dispatcher->schedule($this->event, $this->template))->toThrow(SendingBlocked::class, 'anını seçin')
        ->and(fn () => $this->dispatcher->schedule($this->event, $this->template, offsetMinutes: -1))->toThrow(SendingBlocked::class, 'Süre');
})->group('TG-APP-17');

test('gönderim kapalıyken zamanlanmış emir bekler; açılınca gönderilir. İptal edilen emir gönderilmez', function (): void {
    WhatsAppFixtures::approved($this->event, 1);
    WhatsAppFixtures::configure(enabled: false);
    $send = $this->dispatcher->schedule($this->event, $this->template, offsetMinutes: 60);
    $cancelled = $this->dispatcher->schedule($this->event, WhatsAppFixtures::template(TemplateType::Reminder), offsetMinutes: 120);
    expect($this->dispatcher->cancel($cancelled, 'Vazgeçildi.'))->toBeTrue()
        ->and($this->dispatcher->cancel($cancelled))->toBeFalse();

    Carbon::setTestNow(Carbon::parse('2026-12-02 17:05:00', 'UTC'));
    expect(app(ScheduledSends::class)->dispatchDue())->toBe(0)->and($send->refresh()->status)->toBe(SendStatus::Scheduled);

    WhatsAppFixtures::configure();
    expect(app(ScheduledSends::class)->dispatchDue())->toBe(1)
        ->and($send->refresh()->status)->toBe(SendStatus::Dispatched)
        ->and($cancelled->refresh()->status)->toBe(SendStatus::Cancelled)
        ->and($cancelled->cancel_reason)->toBe('Vazgeçildi.');
    Http::assertSentCount(1);
})->group('TG-APP-17');

test('anı gelen emir etkinlik iptal edildiyse veya sona erdiyse iptal olur, mesaj gitmez', function (string $case): void {
    WhatsAppFixtures::approved($this->event, 1);
    $send = $this->dispatcher->schedule($this->event, $this->template, at: Carbon::parse('2026-12-02 17:00:00', 'UTC'));

    if ($case === 'iptal') {
        $this->event->update(['cancelled_at' => now(), 'cancellation_note' => 'Ertelendi.']);
        Carbon::setTestNow(Carbon::parse('2026-12-02 17:00:00', 'UTC'));
    } else {
        Carbon::setTestNow(Carbon::parse('2026-12-02 21:00:00', 'UTC'));
    }

    app(ScheduledSends::class)->dispatchDue();

    expect($send->refresh()->status)->toBe(SendStatus::Cancelled)
        ->and($send->cancel_reason)->toBe($case === 'iptal' ? 'Etkinlik iptal edildi; yalnızca iptal bildirimi gönderilebilir.' : 'Etkinlik sona erdi.');
    Http::assertNothingSent();
})->with(['iptal', 'bitti'])->group('TG-APP-17');

test('90 günden eski webhook kayıtları silinir', function (): void {
    foreach ([100, 10] as $days) {
        $event = new WebhookEvent;
        $event->forceFill(['event_key' => hash('sha256', (string) $days), 'wamid' => 'w'.$days, 'status' => 'sent', 'outcome' => 'applied']);
        $event->created_at = now()->subDays($days);
        $event->save();
    }

    expect(app(ScheduledSends::class)->pruneWebhookEvents())->toBe(1)
        ->and(WebhookEvent::query()->pluck('wamid')->all())->toBe(['w10']);
})->group('TG-APP-18');
