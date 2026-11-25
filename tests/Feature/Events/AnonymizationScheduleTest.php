<?php

declare(strict_types=1);

use App\Domain\Events\EventSettings;
use App\Domain\Settings\Settings;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Participant;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Carbon;

/*
| Zamanlanmış anonimleştirme (TG-SEC-15; docs/kararlar.md K-D1-09): her gece, son etkinliğinden
| participants.anonymize_after_months ay geçen kişilerin adı, telefonu ve e-postası silinir; sayısal özet kalır;
| tekrar çalışması zararsızdır; günlüğe kişisel veri yazılmaz.
*/

function anonymizationEvent(): CallbackEvent
{
    $event = collect(app(Schedule::class)->events())->first(static fn ($event): bool => $event->description === 'participant-anonymization');

    expect($event)->toBeInstanceOf(CallbackEvent::class);

    return $event;
}

afterEach(function (): void {
    Carbon::setTestNow();
});

test('iş her gece İstanbul saatiyle 03:15 çalışır, süreç başlatmaz, çakışmaz', function (): void {
    $event = anonymizationEvent();

    expect($event->getExpression())->toBe('15 3 * * *')
        ->and($event->timezone)->toBe('Europe/Istanbul')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->command)->toBeNull();
})->group('TG-SEC-15', 'TG-ARC-01');

test('son etkinlikten süre dolunca kişisel veri silinir, sayısal özet kalır; ikinci çalışma bir şey değiştirmez', function (): void {
    Carbon::setTestNow(Carbon::parse('2025-01-10 19:00', 'UTC'));
    $old = Event::factory()->published()->startingAt(Carbon::parse('2025-01-15 19:00', 'UTC'))->create(['title' => 'Eski Ders']);
    $recent = Event::factory()->published()->startingAt(Carbon::parse('2025-12-01 19:00', 'UTC'))->create(['title' => 'Yakın Ders']);
    $gone = EventRegistration::factory()->for($old)->phone(1)->approved()->create(['email' => 'ayse@ornek.test', 'city' => 'Konya', 'note' => 'Not']);
    EventRegistration::factory()->for($old)->phone(2)->create();
    $kept = EventRegistration::factory()->for($recent)->phone(2)->create();

    // Kişi 1'in son etkinliği 2025-01-15: 12 ay sonra (2026-01-15'ten sonra) anonimleşir. Kişi 2'nin son etkinliği 2025-12-01.
    Carbon::setTestNow(Carbon::parse('2026-01-16 00:30', 'UTC'));
    $path = storage_path('logs/anonim-'.bin2hex(random_bytes(4)).'.log');
    config(['logging.channels.anonim_testi' => ['driver' => 'single', 'path' => $path], 'logging.default' => 'anonim_testi']);

    try {
        anonymizationEvent()->run(app());
        $log = (string) file_get_contents($path);
    } finally {
        @unlink($path);
    }

    $gone->refresh();
    $first = Participant::query()->where('id', $gone->participant_id)->sole();

    expect($first->isAnonymized())->toBeTrue()
        ->and([$first->full_name, $first->phone_e164, $first->email])->toBe([null, null, null])
        ->and([$gone->full_name, $gone->phone_e164, $gone->email, $gone->city, $gone->note])->toBe([null, null, null, null, null])
        ->and($gone->status->value)->toBe('approved')
        ->and($gone->consent_version)->toBeNull()
        ->and($old->approvedCount())->toBe(1)
        ->and($kept->refresh()->full_name)->toBe('Fatma Kaya')
        ->and($log)->toContain('"count":1')->not->toContain('555')->not->toContain('Mehmet');

    $updatedAt = $first->updated_at;
    anonymizationEvent()->run(app());

    expect(Participant::query()->whereNotNull('anonymized_at')->count())->toBe(1)
        ->and($first->refresh()->updated_at?->eq($updatedAt))->toBeTrue();
})->group('TG-SEC-15', 'TG-SEC-13');

test('süre ayardan okunur (en az 1 ay)', function (): void {
    Carbon::setTestNow(Carbon::parse('2026-01-01 10:00', 'UTC'));
    $event = Event::factory()->published()->startingAt(Carbon::parse('2026-01-02 19:00', 'UTC'))->create();
    $registration = EventRegistration::factory()->for($event)->phone(3)->create();
    app(Settings::class)->set(EventSettings::ANONYMIZE_AFTER_MONTHS, 2);

    Carbon::setTestNow(Carbon::parse('2026-02-15 10:00', 'UTC'));
    anonymizationEvent()->run(app());
    expect($registration->refresh()->isAnonymized())->toBeFalse();

    Carbon::setTestNow(Carbon::parse('2026-03-03 10:00', 'UTC'));
    anonymizationEvent()->run(app());
    expect($registration->refresh()->isAnonymized())->toBeTrue();
})->group('TG-SEC-15');
