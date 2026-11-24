<?php

declare(strict_types=1);

use App\Domain\Sayings\SayingText;
use App\Domain\Sayings\SignedQuote;

test('metin normalleştirici: büyük-küçük harf, şapka, noktalama ve boşluk farkları yok sayılır', function (): void {
    $variants = [
        'İrfân gönül işidir.',
        'irfan, gönül işidir!',
        '  IRFAN   GÖNÜL İŞİDİR ',
        '“İrfân” — gönül işidir…',
    ];

    expect(SayingText::normalize($variants[0]))->toBe('irfan gönül işidir')
        ->and(SayingText::normalize($variants[2]))->toBe('ırfan gönül işidir')
        ->and(array_unique(array_map(SayingText::normalize(...), [$variants[0], $variants[1], $variants[3]])))->toHaveCount(1)
        ->and(SayingText::fingerprint($variants[0]))->toBe(SayingText::fingerprint($variants[1]))->toHaveLength(64)
        ->and(SayingText::normalize("Allah’a ve Allah'a"))->toBe('allah a ve allah a');
})->group('TG-APP-11');

test('metin temizleyici satır sonlarını korur, fazla boşlukları atar', function (): void {
    expect(SayingText::clean("  Birinci   satır \r\n\t ikinci\u{00A0}\u{00A0}satır  "))->toBe("Birinci satır\nikinci satır");
});

test('imzalı kopya metni “…” — Aykut Tosun biçimindedir', function (): void {
    expect(SignedQuote::make(' Niyet kalbin kıblesidir. '))->toBe('“Niyet kalbin kıblesidir.” — Aykut Tosun')
        ->and(SignedQuote::make('Söz', 'Başka İmza'))->toBe('“Söz” — Başka İmza');
})->group('TG-APP-11');

test('saran tırnaklar atılır, içteki tırnaklar korunur', function (string $input, string $expected): void {
    expect(SignedQuote::unquote($input))->toBe($expected);
})->with([
    ['"Niyet kalbin kıblesidir."', 'Niyet kalbin kıblesidir.'],
    ['“Niyet kalbin kıblesidir.”', 'Niyet kalbin kıblesidir.'],
    ['«Söz»', 'Söz'],
    ['"Bir" ve "iki"', '"Bir" ve "iki"'],
    ['Rabbin "bir" olduğunu', 'Rabbin "bir" olduğunu'],
    ['"', '"'],
]);
