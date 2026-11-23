<?php

declare(strict_types=1);

use App\Domain\Text\ReadingTime;

test('dakikada 200 kelimeyle okuma süresi hesaplanır, en az 1 dakika', function (int $words, int $minutes): void {
    $text = trim(str_repeat('kelime ', $words));

    expect(ReadingTime::minutes($text))->toBe($minutes);
})->with([
    [0, 1],
    [50, 1],
    [299, 1],
    [300, 2],
    [400, 2],
    [1000, 5],
    [1099, 5],
])->group('TG-APP-08');

test('kelimeler boşluklara göre sayılır', function (): void {
    expect(ReadingTime::words("Bir  iki\nüç\tdört — beş"))->toBe(6)
        ->and(ReadingTime::words(''))->toBe(0);
})->group('TG-APP-08');
