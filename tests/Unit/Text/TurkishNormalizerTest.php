<?php

declare(strict_types=1);

use App\Domain\Text\TurkishNormalizer;

test('Türkçe kurallarla küçültür ve şapkalı harfleri sadeleştirir', function (string $input, string $expected): void {
    expect(TurkishNormalizer::normalize($input))->toBe($expected);
})->with([
    'İ → i' => ['İRFÂN', 'irfan'],
    'I → ı' => ['IŞIK', 'ışık'],
    'şapkalı' => ['Kâmil Îmân Ûlûhiyet', 'kamil iman uluhiyet'],
    'karışık' => ['İstanbul’da Irmak', 'istanbul’da ırmak'],
    'boşluklar' => ["  çok   boşluklu\n\tmetin  ", 'çok boşluklu metin'],
    'ayrıştırılmış İ' => ["I\u{0307}lim", 'ilim'],
    'ayrıştırılmış â' => ["a\u{0302}lem", 'alem'],
])->group('TG-DB-06');

test('aynı sözcüğün farklı yazımları aynı arama metnini verir', function (): void {
    $variants = array_map(TurkishNormalizer::searchable(...), ['irfan', 'İRFÂN', 'irfân', 'İrfân']);

    expect(array_unique($variants))->toBe(['irfan']);
})->group('TG-DB-06', 'TG-APP-22');

test('arama metni noktalamayı boşluğa çevirir ve kelimelere ayırır', function (): void {
    expect(TurkishNormalizer::searchable("Kur'ân-ı Kerîm, (Bakara 2/255)."))->toBe('kur an ı kerim bakara 2 255')
        ->and(TurkishNormalizer::tokens('  Hakk’a  dönüş! '))->toBe(['hakk', 'a', 'dönüş'])
        ->and(TurkishNormalizer::tokens(' ... '))->toBe([]);
})->group('TG-DB-06');
