<?php

declare(strict_types=1);

use App\Domain\Statistics\StatsPeriod;
use Carbon\CarbonImmutable;

/*
| İstatistik dönemleri (TG-APP-25, İG §8): dönem bugünü içerir; "Tüm zamanlar"ın ilk günü yoktur.
*/

test('dönemin ilk günü bugünü de sayar', function (StatsPeriod $period, ?string $first): void {
    $today = CarbonImmutable::parse('2026-11-25 15:30:00', 'Europe/Istanbul');

    expect($period->firstDay($today)?->toDateString())->toBe($first);
})->with([
    [StatsPeriod::Last7Days, '2026-11-19'],
    [StatsPeriod::Last30Days, '2026-10-27'],
    [StatsPeriod::Last90Days, '2026-08-28'],
    [StatsPeriod::Last365Days, '2025-11-26'],
    [StatsPeriod::AllTime, null],
])->group('TG-APP-25');

test('grafik en çok 365 gün gösterir; seçenekler Türkçe', function (): void {
    expect(StatsPeriod::Last7Days->chartDays())->toBe(7)
        ->and(StatsPeriod::AllTime->chartDays())->toBe(365)
        ->and(StatsPeriod::options())->toBe([
            '7' => 'Son 7 gün',
            '30' => 'Son 30 gün',
            '90' => 'Son 90 gün',
            '365' => 'Son 12 ay',
            'tumu' => 'Tüm zamanlar',
        ]);
})->group('TG-APP-25');
