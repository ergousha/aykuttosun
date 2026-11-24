<?php

declare(strict_types=1);

use App\Domain\DailyWisdom\DailySayingPicker;
use App\Domain\DailyWisdom\WisdomDate;

test('aynı gün aynı söz: seçim deterministiktir ve havuzun sırasından bağımsızdır', function (): void {
    $pool = range(1, 55);
    $shuffled = $pool;
    shuffle($shuffled);

    $first = DailySayingPicker::pick('2026-11-24', $pool);

    expect($first)->toBeInt()->toBeIn($pool)
        ->and(DailySayingPicker::pick('2026-11-24', $pool))->toBe($first)
        ->and(DailySayingPicker::pick('2026-11-24', $shuffled))->toBe($first)
        ->and(DailySayingPicker::pick('2026-11-24', [...$pool, ...$pool]))->toBe($first);
})->group('TG-APP-06');

test('ardışık günlerde farklı söz: havuzda en az iki söz varsa iki gün art arda aynı söz çıkmaz', function (array $pool): void {
    $date = '2025-12-20';
    $previous = DailySayingPicker::pick($date, $pool);

    for ($day = 1; $day <= 400; $day++) {
        $date = WisdomDate::addDays($date, 1);
        $current = DailySayingPicker::pick($date, $pool);

        expect($current)->not->toBe($previous, $date);
        $previous = $current;
    }
})->with([
    'iki söz' => [[4, 9]],
    'üç söz' => [[3, 1, 2]],
    'eski sitenin 55 sözü' => [range(1, 55)],
    'aralıklı kimlikler' => [[5, 17, 23, 42, 99, 120, 121]],
])->group('TG-APP-06');

test('bir devirde (havuz boyu kadar gün) her söz tam bir kez çıkar; devirlerin sırası farklıdır', function (): void {
    $pool = range(10, 29);
    $start = 20 * (int) ceil(WisdomDate::dayNumber('2026-01-01') / 20);
    $cycle = [];
    $next = [];

    for ($offset = 0; $offset < 20; $offset++) {
        $cycle[] = DailySayingPicker::pick(gmdate('Y-m-d', ($start + $offset) * 86400), $pool);
        $next[] = DailySayingPicker::pick(gmdate('Y-m-d', ($start + 20 + $offset) * 86400), $pool);
    }

    expect(array_unique($cycle))->toHaveCount(20)
        ->and(array_unique($next))->toHaveCount(20)
        ->and($next)->not->toBe($cycle);
})->group('TG-APP-06');

test('metin düzenlemesi seçimi değiştirmez; seçim yalnızca kimliklere dayanır', function (): void {
    expect(DailySayingPicker::pick('2026-03-01', [1, 2, 3, 4]))->toBe(DailySayingPicker::pick('2026-03-01', [4, 3, 2, 1]));
})->group('TG-APP-06');

test('boş havuz null, tek söz her gün aynı söz; geçersiz kimlikler atlanır', function (): void {
    expect(DailySayingPicker::pick('2026-11-24', []))->toBeNull()
        ->and(DailySayingPicker::pick('2026-11-24', [0, -3]))->toBeNull()
        ->and(DailySayingPicker::pick('2026-11-24', [7]))->toBe(7)
        ->and(DailySayingPicker::pick('2026-11-25', [7, 0]))->toBe(7);
})->group('TG-APP-06');

test('1970 öncesi günler de (negatif gün numarası) seçilir', function (): void {
    expect(DailySayingPicker::pick('1969-12-31', [1, 2, 3]))->toBeIn([1, 2, 3])
        ->and(DailySayingPicker::pick('1969-12-31', [1, 2]))->not->toBe(DailySayingPicker::pick('1970-01-01', [1, 2]));
})->group('TG-APP-06');
