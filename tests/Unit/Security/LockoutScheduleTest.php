<?php

declare(strict_types=1);

use App\Domain\Security\LockoutSchedule;

test('5 hatalı denemede 1 dk, sonraki her 5 denemede 5, 15 ve 60 dk bekleme', function (int $failures, ?int $minutes): void {
    expect((new LockoutSchedule)->lockoutMinutesAfter($failures))->toBe($minutes);
})->with([
    [1, null],
    [4, null],
    [5, 1],
    [6, null],
    [9, null],
    [10, 5],
    [15, 15],
    [20, 60],
    [25, 60],
    [100, 60],
])->group('TG-SEC-02');

test('kalan süre yukarı yuvarlanan dakika olarak gösterilir, en az 1', function (int $seconds, int $minutes): void {
    expect(LockoutSchedule::remainingMinutes($seconds))->toBe($minutes);
})->with([
    [1, 1],
    [60, 1],
    [61, 2],
    [300, 5],
    [3600, 60],
])->group('TG-SEC-02');

test('eşik ve kademeler ayarlanabilir; geçersiz takvim reddedilir', function (): void {
    $schedule = new LockoutSchedule(3, [2, 10]);

    expect($schedule->lockoutMinutesAfter(3))->toBe(2)
        ->and($schedule->lockoutMinutesAfter(6))->toBe(10)
        ->and($schedule->lockoutMinutesAfter(9))->toBe(10)
        ->and(fn (): LockoutSchedule => new LockoutSchedule(0))->toThrow(InvalidArgumentException::class)
        ->and(fn (): LockoutSchedule => new LockoutSchedule(5, []))->toThrow(InvalidArgumentException::class);
})->group('TG-SEC-02');
