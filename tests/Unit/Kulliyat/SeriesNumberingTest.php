<?php

declare(strict_types=1);

use App\Domain\Kulliyat\SeriesNumbering;

test('sıradaki numara serideki en büyük numaranın bir fazlasıdır; boş seride 1', function (array $taken, int $expected): void {
    expect(SeriesNumbering::next($taken))->toBe($expected);
})->with([
    'boş seri' => [[], 1],
    'ardışık' => [[1, 2, 3], 4],
    'boşluk doldurulmaz' => [[1, 2, 4], 5],
    'sırasız ve dizgi' => [['3', 1, null, '2'], 4],
    'üst sınır aşılmaz' => [[SeriesNumbering::MAX], SeriesNumbering::MAX],
])->group('TG-APP-07');

test('numara seri içinde benzersiz ve 1 ile üst sınır arasında olmalıdır', function (): void {
    expect(SeriesNumbering::isAvailable(3, [1, 2]))->toBeTrue()
        ->and(SeriesNumbering::isAvailable(2, [1, '2']))->toBeFalse()
        ->and(SeriesNumbering::isAvailable(0, []))->toBeFalse()
        ->and(SeriesNumbering::isAvailable(-1, []))->toBeFalse()
        ->and(SeriesNumbering::isAvailable(SeriesNumbering::MAX + 1, []))->toBeFalse()
        ->and(SeriesNumbering::isValid(SeriesNumbering::MAX))->toBeTrue();
})->group('TG-APP-07');

test('seri etiketi eski sitedeki biçimlerdedir', function (): void {
    expect(SeriesNumbering::label(' İrfan Risaleleri ', 1))->toBe('İrfan Risaleleri – 1')
        ->and(SeriesNumbering::shortLabel('İrfan Risaleleri', 3))->toBe('İrfan Risaleleri 3');
})->group('TG-APP-07');
