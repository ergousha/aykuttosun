<?php

declare(strict_types=1);

use App\Domain\Operations\OperationSettings;

/*
| Operasyon ayarları (TG-DB-10, TG-APP-24): çöp kutusu saklama süresi 1–365 gün; varsayılanlar.
*/

test('saklama süresi 1 ile 365 gün arasına sıkıştırılır', function (mixed $input, int $days): void {
    expect(OperationSettings::clampRetentionDays($input))->toBe($days);
})->with([
    [30, 30],
    ['45', 45],
    [0, 1],
    [-5, 1],
    [1000, 365],
    ['abc', 30],
    [null, 30],
])->group('TG-DB-10');

test('varsayılanlar: önbellek açık, 30 gün', function (): void {
    expect(OperationSettings::DEFAULTS)->toBe([
        'page_cache.enabled' => true,
        'trash.retention_days' => 30,
    ]);
})->group('TG-DB-10', 'TG-APP-24');
