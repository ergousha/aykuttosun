<?php

declare(strict_types=1);

use App\Domain\DailyWisdom\VerseReference;

/**
 * Eski sitenin (legacy dalı assets/data.js geçmişi) ve tefekkurdenizi.com eşitlemesinin gerçek kaynak dizgileri.
 */
dataset('eski âyet kaynakları', [
    ['Bakara Suresi, 110', 'Bakara Suresi', null, '110'],
    ['Bakara Suresi, 111', 'Bakara Suresi', null, '111'],
    ['Bakara Suresi, 104', 'Bakara Suresi', null, '104'],
    ['Bakara Sûresi, 101', 'Bakara Sûresi', null, '101'],
    ['Zümer Sûresi, 39/9', 'Zümer Sûresi', 39, '9'],
    ['Âl-i İmrân Sûresi, 3/190-191', 'Âl-i İmrân Sûresi', 3, '190-191'],
]);

test('eski kaynak dizgisi sûre adı, sûre no ve âyet no alanlarına kayıpsız ayrışır', function (string $source, string $name, ?int $surah, string $ayah): void {
    $reference = VerseReference::parse($source);

    expect($reference->surahName)->toBe($name)
        ->and($reference->surahNumber)->toBe($surah)
        ->and($reference->ayah)->toBe($ayah)
        ->and($reference->isParsed())->toBeTrue()
        ->and($reference->format())->toBe($source);
})->with('eski âyet kaynakları')->group('TG-APP-06');

test('database/legacy/data.js içindeki günün âyeti kaynağı kayıpsız ayrışır', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/database/legacy/data.js');
    preg_match('/"ayet"\s*:\s*\{[^}]*"kaynak"\s*:\s*"([^"]+)"/s', $source, $match);

    expect($match[1] ?? null)->not->toBeNull();

    $reference = VerseReference::parse($match[1]);

    expect($reference->isParsed())->toBeTrue()->and($reference->format())->toBe($match[1]);
})->group('TG-APP-06');

test('alışılmadık yazım olduğu gibi korunur', function (string $source): void {
    $reference = VerseReference::parse($source);

    expect($reference->isParsed())->toBeFalse()
        ->and($reference->surahName)->toBe(trim($source))
        ->and($reference->format())->toBe(trim($source));
})->with([
    'virgülsüz' => ['Bakara 110'],
    'çift boşluk' => ['Bakara Suresi,  110'],
    'geçersiz sûre no' => ['Bakara Suresi, 200/5'],
    'yalnızca ad' => ['  Fâtiha Sûresi '],
    'boş' => [''],
])->group('TG-APP-06');

test('alanlardan biçim üretilir', function (): void {
    expect(new VerseReference('Zümer Sûresi', 39, '9')->format())->toBe('Zümer Sûresi, 39/9')
        ->and(new VerseReference('Bakara Sûresi', null, ' 255 ')->format())->toBe('Bakara Sûresi, 255')
        ->and(new VerseReference('', 2, '255')->format())->toBe('2/255')
        ->and(new VerseReference('İhlâs Sûresi', 112, '')->format())->toBe('İhlâs Sûresi');
});
