<?php

declare(strict_types=1);

use App\Domain\DailyWisdom\WisdomDate;
use Carbon\CarbonImmutable;

test('gün İstanbul saatine göre değişir: UTC 20:59 ile 21:00 ayrı günlerdir', function (): void {
    expect(WisdomDate::today(CarbonImmutable::parse('2026-11-24 20:59:59', 'UTC')))->toBe('2026-11-24')
        ->and(WisdomDate::today(CarbonImmutable::parse('2026-11-24 21:00:00', 'UTC')))->toBe('2026-11-25')
        ->and(WisdomDate::today(CarbonImmutable::parse('2026-11-24 21:00:00', 'UTC'), 'UTC'))->toBe('2026-11-24');
})->group('TG-APP-06');

test('sonraki gece yarısı ve günün başlangıcı UTC olarak verilir', function (): void {
    $next = WisdomDate::nextMidnight(CarbonImmutable::parse('2026-11-24 10:00:00', 'Europe/Istanbul'));

    expect($next->toIso8601String())->toBe('2026-11-24T21:00:00+00:00')
        ->and(WisdomDate::startOf('2026-11-25')->equalTo($next))->toBeTrue()
        ->and(WisdomDate::nextMidnight(CarbonImmutable::parse('2026-11-24 23:59:59', 'Europe/Istanbul'))->toIso8601String())->toBe('2026-11-24T21:00:00+00:00');
})->group('TG-APP-06');

test('gün aritmetiği ve gün numarası', function (): void {
    expect(WisdomDate::addDays('2026-12-31', 1))->toBe('2027-01-01')
        ->and(WisdomDate::addDays('2026-03-01', -1))->toBe('2026-02-28')
        ->and(WisdomDate::dayNumber('1970-01-02'))->toBe(1)
        ->and(WisdomDate::dayNumber('2026-11-25') - WisdomDate::dayNumber('2026-11-24'))->toBe(1);
});

test('geçersiz gün reddedilir', function (string $date): void {
    expect(WisdomDate::isValid($date))->toBeFalse()
        ->and(fn (): int => WisdomDate::dayNumber($date))->toThrow(InvalidArgumentException::class);
})->with(['2026-02-30', '2026-13-01', '24.11.2026', '', '2026-1-1']);
