<?php

declare(strict_types=1);

use App\Domain\Text\TurkishSlugger;

test('Türkçe harfleri dönüştürerek slug üretir', function (string $input, string $expected): void {
    expect(TurkishSlugger::slugify($input))->toBe($expected);
})->with([
    ['Çiçek Ğ Işık İnci Öykü Şükür Üzüm', 'cicek-g-isik-inci-oyku-sukur-uzum'],
    ['Kâmil Îmân Ûlûhiyet', 'kamil-iman-uluhiyet'],
    ['Hakiki Tevhid: Kalbin "Bir"e Yönelişi!', 'hakiki-tevhid-kalbin-bir-e-yonelisi'],
    ['  --Gönül   Yolculuğu--  ', 'gonul-yolculugu'],
    ['Allah’a Tevekkül (2. Bölüm)', 'allah-a-tevekkul-2-bolum'],
    ['Crème brûlée', 'creme-brulee'],
])->group('TG-APP-08');

test('harf içermeyen metinde yedek değer kullanılır, Arapça harfler Latin karşılığına çevrilir', function (): void {
    expect(TurkishSlugger::slugify('★ ✦ —'))->toBe('icerik')
        ->and(TurkishSlugger::slugify('بسم الله'))->toBe('bsm-allh')
        ->and(TurkishSlugger::slugify('!!!', 'siir'))->toBe('siir');
})->group('TG-APP-08');

test('uzun başlık kelime sınırında kısaltılır', function (): void {
    $slug = TurkishSlugger::slugify(str_repeat('gönül yolculuğu ', 30));

    expect(strlen($slug))->toBeLessThanOrEqual(TurkishSlugger::MAX_LENGTH)
        ->and($slug)->not->toEndWith('-')
        ->and($slug)->toEndWith('yolculugu');

    expect(strlen(TurkishSlugger::slugify(str_repeat('a', 300))))->toBe(TurkishSlugger::MAX_LENGTH);
})->group('TG-APP-08');

test('kullanılan slug sayı ekiyle benzersizleşir', function (): void {
    $taken = ['ihlas', 'ihlas-2'];

    expect(TurkishSlugger::unique('ihlas', fn (string $slug): bool => in_array($slug, $taken, true)))->toBe('ihlas-3')
        ->and(TurkishSlugger::unique('sukur', fn (string $slug): bool => in_array($slug, $taken, true)))->toBe('sukur');
})->group('TG-APP-08');
