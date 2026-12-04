<?php

declare(strict_types=1);

use App\Domain\Events\EventAvailability;
use App\Domain\Events\EventMedium;
use App\Domain\Events\EventSchedule;
use App\Domain\Events\EventStatus;
use App\Domain\Events\RegistrationClosure;
use Carbon\CarbonImmutable;

/*
| Etkinlik durumu ve son başvuru kuralları (#65; kontenjan kontrolü kaldırılmıştır, TG-APP-16).
*/

function utcAt(string $moment): CarbonImmutable
{
    return CarbonImmutable::parse($moment, 'UTC');
}

/**
 * Varsayılan: 2026-12-02 19:00–20:30 UTC, Zoom, kayıt zorunlu.
 */
function eventAvailabilityAt(string $now, array $overrides = []): EventAvailability
{
    $o = [
        'medium' => EventMedium::Zoom,
        'required' => true,
        'cancelled' => false,
        'schedule' => new EventSchedule(utcAt('2026-12-02 19:00'), utcAt('2026-12-02 20:30')),
        ...$overrides,
    ];

    return new EventAvailability($o['medium'], $o['required'], $o['cancelled'], $o['schedule'], utcAt($now));
}

test('bitişsiz etkinlik varsayılan sürede biter; son başvuru boşsa başlangıçtır', function (): void {
    $schedule = new EventSchedule(utcAt('2026-12-02 19:00'));

    expect($schedule->effectiveEndsAt()->toDateTimeString())->toBe('2026-12-02 21:00:00')
        ->and($schedule->effectiveRegistrationClosesAt()->toDateTimeString())->toBe('2026-12-02 19:00:00')
        ->and($schedule->isOver(utcAt('2026-12-02 20:59')))->toBeFalse()
        ->and($schedule->isOver(utcAt('2026-12-02 21:00')))->toBeTrue()
        ->and($schedule->hasStarted(utcAt('2026-12-02 18:59')))->toBeFalse()
        ->and($schedule->hasStarted(utcAt('2026-12-02 19:00')))->toBeTrue();
});

test('anlar UTC\'ye çevrilir', function (): void {
    $schedule = new EventSchedule(CarbonImmutable::parse('2026-12-02 22:00', 'Europe/Istanbul'));

    expect($schedule->startsAt->toDateTimeString())->toBe('2026-12-02 19:00:00')
        ->and($schedule->startsAt->timezoneName)->toBe('UTC');
});

test('zaman kuralları Türkçe hatalarla denetlenir', function (): void {
    expect(new EventSchedule(utcAt('2026-12-02 19:00'), utcAt('2026-12-02 19:00'))->errors())
        ->toBe(['ends_at' => 'Bitiş saati başlangıç saatinden sonra olmalıdır.'])
        ->and(new EventSchedule(utcAt('2026-12-02 19:00'), null, utcAt('2026-12-02 19:00'))->errors())
        ->toBe(['registration_opens_at' => 'Başvuruların açılışı son başvuru tarihinden önce olmalıdır.'])
        ->and(new EventSchedule(utcAt('2026-12-02 19:00'), utcAt('2026-12-02 20:00'), null, utcAt('2026-12-02 20:01'))->errors())
        ->toBe(['registration_closes_at' => 'Son başvuru tarihi etkinliğin bitişinden sonra olamaz.'])
        ->and(new EventSchedule(utcAt('2026-12-02 19:00'), utcAt('2026-12-02 20:00'), utcAt('2026-11-30 09:00'), utcAt('2026-12-02 18:00'))->errors())
        ->toBe([]);
});

test('önbellek yenileme anları: gelecekteki başvuru açılışı/kapanışı, başlangıç ve bitiş, sıralı ve tekrarsız', function (): void {
    $schedule = new EventSchedule(utcAt('2026-12-02 19:00'), utcAt('2026-12-02 20:30'), utcAt('2026-12-01 09:00'));

    expect(array_map(static fn (CarbonImmutable $m): string => $m->toDateTimeString(), $schedule->boundariesAfter(utcAt('2026-11-30 00:00'))))
        ->toBe(['2026-12-01 09:00:00', '2026-12-02 19:00:00', '2026-12-02 20:30:00'])
        ->and($schedule->boundariesAfter(utcAt('2026-12-02 19:30')))->toHaveCount(1)
        ->and($schedule->boundariesAfter(utcAt('2026-12-03 00:00')))->toBe([]);
});

test('Zoom etkinliği: açık → son başvuru → tamamlandı', function (): void {
    expect(eventAvailabilityAt('2026-11-30 12:00')->status())->toBe(EventStatus::RegistrationOpen)
        ->and(eventAvailabilityAt('2026-11-30 12:00')->closure())->toBeNull()
        ->and(eventAvailabilityAt('2026-11-30 12:00')->isRegistrationOpen())->toBeTrue()
        ->and(eventAvailabilityAt('2026-12-02 19:00')->status())->toBe(EventStatus::Planned)
        ->and(eventAvailabilityAt('2026-12-02 19:00')->closure())->toBe(RegistrationClosure::DeadlinePassed)
        ->and(eventAvailabilityAt('2026-12-02 20:30')->status())->toBe(EventStatus::Completed)
        ->and(eventAvailabilityAt('2026-12-02 20:30')->closure())->toBe(RegistrationClosure::Completed)
        ->and(eventAvailabilityAt('2026-12-02 20:30')->isUpcoming())->toBeFalse()
        ->and(eventAvailabilityAt('2026-12-02 20:29')->isUpcoming())->toBeTrue();
})->group('TG-APP-16');

test('henüz açılmamış başvuru ve iptal', function (): void {
    $notYet = ['schedule' => new EventSchedule(utcAt('2026-12-02 19:00'), utcAt('2026-12-02 20:30'), utcAt('2026-12-01 09:00'))];

    expect(eventAvailabilityAt('2026-11-30 12:00', $notYet)->closure())->toBe(RegistrationClosure::NotYetOpen)
        ->and(eventAvailabilityAt('2026-11-30 12:00', $notYet)->status())->toBe(EventStatus::Planned)
        ->and(eventAvailabilityAt('2026-12-01 09:00', $notYet)->closure())->toBeNull()
        ->and(eventAvailabilityAt('2026-11-30 12:00', ['cancelled' => true])->status())->toBe(EventStatus::Cancelled)
        ->and(eventAvailabilityAt('2026-11-30 12:00', ['cancelled' => true])->closure())->toBe(RegistrationClosure::Cancelled)
        ->and(eventAvailabilityAt('2026-11-30 12:00', ['cancelled' => true])->isUpcoming())->toBeTrue();
})->group('TG-APP-16');

test('YouTube kayıt istemez; yüz yüzede kayıt editörün seçimidir', function (): void {
    $youtube = eventAvailabilityAt('2026-11-30 12:00', ['medium' => EventMedium::YouTube, 'required' => true]);
    $inPersonFree = eventAvailabilityAt('2026-11-30 12:00', ['medium' => EventMedium::InPerson, 'required' => false]);
    $inPersonReg = eventAvailabilityAt('2026-11-30 12:00', ['medium' => EventMedium::InPerson, 'required' => true]);

    expect($youtube->requiresRegistration())->toBeFalse()
        ->and($youtube->closure())->toBe(RegistrationClosure::NotRequired)
        ->and($youtube->status())->toBe(EventStatus::Planned)
        ->and($inPersonFree->closure())->toBe(RegistrationClosure::NotRequired)
        ->and($inPersonReg->status())->toBe(EventStatus::RegistrationOpen);
})->group('TG-APP-14');

test('durumların ve kapanma nedenlerinin Türkçe karşılıkları', function (): void {
    expect(array_map(static fn (EventStatus $s): string => $s->getLabel(), EventStatus::cases()))
        ->toBe(['Planlandı', 'Başvuruya Açık', 'İptal Edildi', 'Tamamlandı'])
        ->and(array_map(static fn (EventStatus $s): string => $s->getColor(), EventStatus::cases()))->each->toBeString()
        ->and(array_map(static fn (EventStatus $s): string => $s->getIcon(), EventStatus::cases()))->each->toStartWith('heroicon-o-')
        ->and(array_map(static fn (RegistrationClosure $c): string => $c->message(), RegistrationClosure::cases()))->each->toEndWith('.');
});
