<?php

declare(strict_types=1);

use App\Domain\Sayings\DuplicateDetector;
use App\Domain\Sayings\SimilarityThreshold;
use App\Domain\Sayings\SimilarSaying;

$pool = [
    3 => 'Niyet kalbin kıblesidir.',
    7 => 'Özlem vuslatın anahtarıdır.',
    9 => 'İhlas yoksa irfan kapısı açılmaz. İhlas gönül penceresindeki perdeleri açar bir bir.',
];

test('tam eşleşme: yazım farkları (şapka, büyük harf, noktalama) aynı söz sayılır', function () use ($pool): void {
    $found = (new DuplicateDetector)->find('“NİYET kalbin kıblesidir”', $pool);

    expect($found)->toHaveCount(1)
        ->and($found[0]->id)->toBe(3)
        ->and($found[0]->exact)->toBeTrue()
        ->and($found[0]->percent())->toBe(100)
        ->and($found[0]->text)->toBe('Niyet kalbin kıblesidir.');
})->group('TG-APP-11');

test('eşiğin üstündeki benzer sözler bulunur, altındakiler bulunmaz', function () use ($pool): void {
    $detector = new DuplicateDetector(0.9);
    $similar = $detector->find('İhlâs yoksa irfân kapısı açılmaz; ihlâs gönül penceresindeki perdeleri açar birer birer.', $pool);

    expect($similar)->toHaveCount(1)
        ->and($similar[0]->id)->toBe(9)
        ->and($similar[0]->exact)->toBeFalse()
        ->and($similar[0]->ratio)->toBeGreaterThanOrEqual(0.9)->toBeLessThan(1.0)
        ->and($detector->find('Özlem kavuşmanın anahtarıdır.', $pool))->toBe([])
        ->and(new DuplicateDetector(0.6)->find('Özlem kavuşmanın anahtarıdır.', $pool)[0]->id ?? null)->toBe(7)
        ->and($detector->threshold())->toBe(0.9);
})->group('TG-APP-11');

test('düzenlenen sözün kendisi yok sayılır; boş metin aranmaz; sonuçlar en benzerden sıralanır', function () use ($pool): void {
    $detector = new DuplicateDetector(0.5);

    expect($detector->find('Niyet kalbin kıblesidir.', $pool, ignoreId: 3))->toBe([])
        ->and($detector->find(' … ', $pool))->toBe([]);

    $found = $detector->find('Niyet kalbin kıblesidir', [1 => 'Niyet kalbin kıblesidir ey', 2 => 'niyet kalbin kıblesidir']);

    expect(array_map(fn (SimilarSaying $match): int => $match->id, $found))->toBe([2, 1]);
})->group('TG-APP-11');

test('benzerlik eşiği ayarı yüzdedir; geçersiz değer varsayılana, aralık dışı sınıra çekilir', function (): void {
    expect(SimilarityThreshold::percent(null))->toBe(90)
        ->and(SimilarityThreshold::percent('85'))->toBe(85)
        ->and(SimilarityThreshold::percent(120))->toBe(100)
        ->and(SimilarityThreshold::percent(10))->toBe(50)
        ->and(SimilarityThreshold::percent('abc'))->toBe(90)
        ->and(SimilarityThreshold::ratio(95))->toBe(0.95);
})->group('TG-APP-11');
