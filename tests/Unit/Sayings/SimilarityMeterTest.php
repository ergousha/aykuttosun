<?php

declare(strict_types=1);

use App\Domain\Sayings\SimilarityMeter;

test('benzerlik ölçer çok baytlı harfleri tek karakter sayar', function (): void {
    // "ş" ↔ "s" tek düzenlemedir; bayt tabanlı levenshtein() bunu 2 sayardı.
    expect(SimilarityMeter::ratio('aşk', 'ask'))->toEqualWithDelta(2 / 3, 1e-9)
        ->and(levenshtein('aşk', 'ask'))->toBe(2)
        ->and(SimilarityMeter::ratio('ğğğğğğğğğğ', 'ğğğğğğğğğg'))->toEqualWithDelta(0.9, 1e-9);
})->group('TG-APP-11');

test('benzerlik oranı simetriktir ve uç durumları doğrudur', function (): void {
    expect(SimilarityMeter::ratio('', ''))->toBe(1.0)
        ->and(SimilarityMeter::ratio('abc', ''))->toBe(0.0)
        ->and(SimilarityMeter::ratio('', 'abc'))->toBe(0.0)
        ->and(SimilarityMeter::ratio('niyet kalbin kıblesidir', 'niyet kalbin kıblesidir'))->toBe(1.0)
        ->and(SimilarityMeter::ratio('kitten', 'sitting'))->toEqualWithDelta(1 - 3 / 7, 1e-9)
        ->and(SimilarityMeter::ratio('sitting', 'kitten'))->toEqualWithDelta(1 - 3 / 7, 1e-9);
})->group('TG-APP-11');

test('eşik denetimi tam hesapla aynı sonucu verir', function (string $a, string $b, float $threshold): void {
    expect(SimilarityMeter::isSimilar($a, $b, $threshold))->toBe(SimilarityMeter::ratio($a, $b) >= $threshold - 1e-9);
})->with([
    ['niyet kalbin kıblesidir', 'niyet kalbin kıblesidr', 0.9],
    ['niyet kalbin kıblesidir', 'niyet kalbin kıblesi', 0.9],
    ['niyet kalbin kıblesidir', 'kalbin kıblesi niyettir', 0.9],
    ['özlem vuslatın anahtarıdır', 'özlem vuslatın anahtarı', 0.9],
    ['özlem vuslatın anahtarıdır', 'özlem vuslatın anahtarı', 0.8],
    ['abcdefghij', 'abcdefghik', 0.9],
    ['abcdefghij', 'abcdefghkk', 0.9],
    ['abcdefghij', 'jihgfedcba', 0.5],
    ['', '', 0.9],
    ['a', '', 0.9],
    ['aaaa', 'bbbb', 0.0],
])->group('TG-APP-11');

test('uzun metinlerde bant dışına çıkan fark erken elenir', function (): void {
    $base = str_repeat('insan katre olduğunu ummanı görünce anlar ', 6);

    expect(SimilarityMeter::isSimilar($base, strrev($base), 0.9))->toBeFalse()
        ->and(SimilarityMeter::isSimilar($base, $base.'x', 0.9))->toBeTrue()
        ->and(SimilarityMeter::isSimilar($base, str_replace('a', 'e', $base), 0.9))->toBeFalse();
})->group('TG-APP-11');
