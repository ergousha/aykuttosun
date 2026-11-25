<?php

declare(strict_types=1);

use App\Domain\Legacy\JsLiteral;
use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacySourceError;
use Tests\Support\Legacy\LegacyFixture;

/*
| Eski sitenin bütün verisi tek nesnede (TG-DB-12, İG §8): türlere göre öğeler gerçek dosyalarla sayılır.
*/

test('gerçek eski veri: her türün kayıt sayısı', function (): void {
    $dataset = LegacyFixture::dataset();

    expect($dataset->items('makaleler'))->toHaveCount(6)
        ->and($dataset->items('denemeler'))->toHaveCount(10)
        ->and($dataset->items('siirler'))->toHaveCount(12)
        ->and($dataset->items('sohbetler'))->toHaveCount(4)
        ->and($dataset->items('risaleler'))->toHaveCount(4)
        ->and($dataset->items('etkinlikler'))->toHaveCount(9)
        ->and($dataset->items('bilinmeyen'))->toBe([])
        ->and($dataset->sayings())->toHaveCount(54)
        ->and($dataset->dailySaying())->toBeString()
        ->and($dataset->risaleTexts())->toHaveKeys(['insan', 'hakiki-tevhid', 'ihsan', 'tevekkul'])
        ->and($dataset->site())->toHaveKeys(['name', 'desc', 'logo', 'portrait', 'motto'])
        ->and($dataset->map('iletisim'))->toHaveKeys(['tel', 'okul', 'aykut'])
        ->and($dataset->verse())->toHaveKeys(['kaynak', 'metin'])
        ->and($dataset->hadith())->toHaveKeys(['kaynak', 'giris', 'metin']);
})->group('TG-DB-12');

test('kanonik metin aynı veriyi verir; özet kararlıdır; with() kopya döndürür', function (): void {
    $dataset = LegacyFixture::dataset();
    $copy = $dataset->with('sozler', ['tek söz']);

    expect(JsLiteral::assignments($dataset->dataJs())['TD'])->toBe($dataset->data())
        ->and(JsLiteral::assignments($dataset->risalelerJs())['TD_RISALE'])->toBe($dataset->risaleTexts())
        ->and($dataset->fingerprint())->toBe(LegacyFixture::dataset()->fingerprint())->toHaveLength(64)
        ->and($copy->sayings())->toBe(['tek söz'])
        ->and($dataset->sayings())->toHaveCount(54)
        ->and($copy->fingerprint())->not->toBe($dataset->fingerprint());
})->group('TG-DB-12');

test('boş veya eksik alanlar', function (): void {
    $dataset = new LegacyDataset(['ayet' => ['metin' => '  '], 'hadis' => 'yanlış', 'sozler' => ['', ' ', 'söz', 5], 'gununSozu' => ' ', 'site' => ['name' => 'Ad', 'sayi' => 3], 'liste' => [1, ['a' => 1]]], []);

    expect($dataset->verse())->toBeNull()
        ->and($dataset->hadith())->toBeNull()
        ->and($dataset->sayings())->toBe(['söz'])
        ->and($dataset->dailySaying())->toBeNull()
        ->and($dataset->site())->toBe(['name' => 'Ad'])
        ->and($dataset->items('liste'))->toBe([['a' => 1]])
        ->and($dataset->map('sozler'))->toBe(['', ' ', 'söz', 5])
        ->and($dataset->map('yok'))->toBe([])
        ->and(LegacyDataset::text(['a' => ' x '], 'a'))->toBe('x')
        ->and(LegacyDataset::text(['a' => 1], 'a'))->toBe('');
})->group('TG-DB-12');

test('okunamayan dosya ve eksik değişken Türkçe iletiyle reddedilir', function (): void {
    expect(fn (): LegacyDataset => LegacyDataset::fromFiles('/olmayan/data.js', '/olmayan/risaleler.js'))
        ->toThrow(LegacySourceError::class, 'Eski veri dosyası okunamıyor: /olmayan/data.js')
        ->and(fn (): LegacyDataset => LegacyDataset::fromSources('window.BASKA = {};', 'window.TD_RISALE = {};'))
        ->toThrow(LegacySourceError::class, 'data.js içinde "window.TD = {…}" nesnesi yok.')
        ->and(fn (): LegacyDataset => LegacyDataset::fromSources('window.TD = {};', 'window.TD_RISALE = {a: };'))
        ->toThrow(LegacySourceError::class, 'risaleler.js okunamadı: Değer bekleniyordu');
})->group('TG-DB-12');
