<?php

declare(strict_types=1);

use App\Domain\Writings\Neighbours;
use App\Domain\Writings\TurkishDate;
use App\Domain\Writings\WritingOrder;

test('tarih eski sitedeki gibi gün, Türkçe ay adı ve yılla yazılır', function (string $date, string $expected): void {
    expect(TurkishDate::long(new DateTimeImmutable($date)))->toBe($expected);
})->with([
    ['2026-08-25', '25 Ağustos 2026'],
    ['2026-08-07', '7 Ağustos 2026'],
    ['2026-01-01', '1 Ocak 2026'],
    ['2026-12-31', '31 Aralık 2026'],
])->group('TG-APP-08');

test('önceki ve sonraki yazı listedeki sıraya göre bulunur; listede olmayan için ikisi de yok', function (): void {
    $items = ['a', 'b', 'c'];

    $first = Neighbours::find($items, static fn (string $item): bool => $item === 'a');
    $middle = Neighbours::find($items, static fn (string $item): bool => $item === 'b');
    $last = Neighbours::find($items, static fn (string $item): bool => $item === 'c');
    $missing = Neighbours::find($items, static fn (string $item): bool => $item === 'x');

    expect([$first->previous, $first->next])->toBe([null, 'b'])
        ->and([$middle->previous, $middle->next])->toBe(['a', 'c'])
        ->and([$last->previous, $last->next])->toBe(['b', null])
        ->and([$missing->previous, $missing->next])->toBe([null, null]);
});

test('liste sırası seçeneklerinin Türkçe adı ve açıklaması vardır', function (): void {
    expect(WritingOrder::Date->getLabel())->toBe('Tarihe göre (yeniden eskiye)')
        ->and(WritingOrder::Manual->getLabel())->toBe('Elle belirlenen sıra')
        ->and(WritingOrder::Date->getDescription())->toContain('Yayın/imza tarihi')
        ->and(WritingOrder::Manual->getDescription())->toContain('sürükleyip')
        ->and(WritingOrder::Date->shortLabel())->toBe('tarih')
        ->and(WritingOrder::Manual->shortLabel())->toBe('elle');
});
