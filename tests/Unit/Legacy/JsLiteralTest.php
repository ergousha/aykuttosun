<?php

declare(strict_types=1);

use App\Domain\Legacy\JsLiteral;
use App\Domain\Legacy\LegacySourceError;
use Tests\Support\Legacy\LegacyFixture;

/*
| Eski sitenin veri dosyaları saf PHP ile okunur (TG-DB-12; sunucuda node ve exec yok, TG-ARC-01). Gerçek dosyalar
| JSON.stringify çıktısıdır; elle düzenlenmiş JavaScript sözdizimi de kabul edilir (docs/kararlar.md K-D4-01).
*/

test('gerçek data.js ve risaleler.js JSON çözümüyle birebir aynı sonucu verir', function (string $file, string $variable): void {
    $source = LegacyFixture::file($file);
    $json = json_decode(rtrim(trim(substr($source, (int) strpos($source, '{'))), ';'), true, 512, JSON_THROW_ON_ERROR);

    expect(JsLiteral::assignments($source))->toBe([$variable => $json]);
})->with([
    ['data.js', 'TD'],
    ['risaleler.js', 'TD_RISALE'],
])->group('TG-DB-12');

test('elle düzenlenmiş JavaScript sözdizimi okunur', function (): void {
    $source = <<<'JS'
        /* Tefekkür Denizi */
        // tek satırlık yorum
        window.TD = {
          site: { name: 'Aykut Tosun', "sub": "", motto: `İlim, kendini var edene götürür.`, },
          sayi: -12, ondalik: .5, us: 1.5e3, onaltilik: 0x1F, artili: +3, nokta: 5.,
          bos: null, tanimsiz: undefined, evet: true, hayir: false,
          liste: [1, 'iki', "üç", [], {},],
          'tırnaklı anahtar': 1, ünlü: 'ç', $dolar: 1, _alt: 2, 3: 'sayı anahtar',
          kacis: 'satır\nsonu \t sekme \'tek\' "çift" \\ \x41 ç \u{1F600} 😀 \0 \b\f\v\r',
          devam: 'bir \
        iki',
        };
        var TD_RISALE = {"insan": {"no": 1}};
        self.X = [];
        JS;

    $result = JsLiteral::assignments($source);

    expect($result['TD']['site'])->toBe(['name' => 'Aykut Tosun', 'sub' => '', 'motto' => 'İlim, kendini var edene götürür.'])
        ->and($result['TD']['sayi'])->toBe(-12)
        ->and($result['TD']['ondalik'])->toBe(0.5)
        ->and($result['TD']['us'])->toBe(1500.0)
        ->and($result['TD']['onaltilik'])->toBe(31)
        ->and($result['TD']['artili'])->toBe(3)
        ->and($result['TD']['nokta'])->toBe(5.0)
        ->and($result['TD']['bos'])->toBeNull()
        ->and($result['TD']['tanimsiz'])->toBeNull()
        ->and($result['TD']['evet'])->toBeTrue()
        ->and($result['TD']['hayir'])->toBeFalse()
        ->and($result['TD']['liste'])->toBe([1, 'iki', 'üç', [], []])
        ->and($result['TD']['tırnaklı anahtar'])->toBe(1)
        ->and($result['TD']['ünlü'])->toBe('ç')
        ->and($result['TD']['$dolar'])->toBe(1)
        ->and($result['TD'][3])->toBe('sayı anahtar')
        ->and($result['TD']['kacis'])->toBe("satır\nsonu \t sekme 'tek' \"çift\" \\ A ç 😀 😀 \0 \x08\f\v\r")
        ->and($result['TD']['devam'])->toBe('bir iki')
        ->and($result['TD_RISALE'])->toBe(['insan' => ['no' => 1]])
        ->and($result['X'])->toBe([]);
})->group('TG-DB-12');

test('tek değer, BOM ve sondaki noktalı virgüller', function (): void {
    expect(JsLiteral::parse("\u{FEFF} {\"a\": [1, 2]} ;;"))->toBe(['a' => [1, 2]])
        ->and(JsLiteral::parse("'metin'"))->toBe('metin')
        ->and(JsLiteral::parse('-0x10'))->toBe(-16)
        ->and(JsLiteral::parse("{1.5: 'a'}"))->toBe(['1.5' => 'a'])
        ->and(JsLiteral::parse("\"\u{00A0}\""))->toBe("\u{00A0}")
        ->and(JsLiteral::parse("\u{00A0}[\u{2028}1\u{2029}]"))->toBe([1])
        ->and(JsLiteral::parse("'\\uD83D tek'"))->toBe("\u{FFFD} tek")
        ->and(JsLiteral::parse("`çok\nsatırlı`"))->toBe("çok\nsatırlı")
        ->and(JsLiteral::parse("'a\\\r\nb'"))->toBe('ab')
        ->and(JsLiteral::parse("'a\\ç'"))->toBe('aç')
        ->and(JsLiteral::assignments("const A = 1; let B = 'b'\nglobalThis . C = {}"))->toBe(['A' => 1, 'B' => 'b', 'C' => []]);
})->group('TG-DB-12');

test('veri olmayan veya bozuk kaynak satır ve sütunla reddedilir', function (string $source, string $message): void {
    expect(fn (): array => JsLiteral::assignments($source))->toThrow(LegacySourceError::class, $message);
})->with([
    'değişken' => ['window.TD = {a: b};', 'Veri olmayan değer: b (satır 1, sütun 17).'],
    'fonksiyon' => ['window.TD = {a: f()};', 'Veri olmayan değer: f'],
    'yer tutucu' => ['window.TD = {a: `x${y}`};', 'yer tutucusu desteklenmez'],
    'kapanmamış dizgi' => ["window.TD = {\n  a: 'abc};", 'Kapanmamış dizgi (satır 2, sütun 6).'],
    'satır sonunda biten dizgi' => ["window.TD = {a: 'ab\nc'};", 'Dizgi satır sonunda kapanmadan bitti'],
    'eksik virgül' => ['window.TD = {a: 1 b: 2};', 'Nesnede "," veya "}" bekleniyordu'],
    'dizide eksik virgül' => ['window.TD = [1 2];', 'Dizide "," veya "]" bekleniyordu'],
    'boş dizi öğesi' => ['window.TD = [1,,2];', 'Dizide boş öğe'],
    'eşittir yok' => ['window.TD {a: 1};', '"=" bekleniyordu'],
    'iki nokta yok' => ['window.TD = {a 1};', '":" bekleniyordu'],
    'dosya bitti' => ['window.TD = ', 'Değer bekleniyordu, dosya bitti'],
    'kapanmamış yorum' => ['window.TD = 1; /* yorum', 'Kapanmamış yorum'],
    'geçersiz sayı' => ['window.TD = -x;', 'Geçersiz sayı'],
    'geçersiz kaçış' => ["window.TD = '\\xZZ';", 'Geçersiz onaltılık kaçış'],
    'geçersiz unicode' => ["window.TD = '\\u{110000}';", 'Geçersiz \\u{…} kaçışı'],
    'boş unicode' => ["window.TD = '\\u{}';", 'Geçersiz \\u{…} kaçışı'],
    'sekizlik kaçış' => ["window.TD = '\\01';", 'Sekizlik kaçış desteklenmez'],
    'yarım kaçış' => ["window.TD = '\\", 'Kaçış dizisi yarıda kaldı'],
    'ad yok' => ['= 1;', 'Anahtar veya ad bekleniyordu'],
    'çok derin' => ['window.TD = '.str_repeat('[', 70).str_repeat(']', 70).';', 'İç içe geçme çok derin'],
])->group('TG-DB-12');

test('tek değerden sonra fazladan içerik reddedilir', function (): void {
    expect(fn (): mixed => JsLiteral::parse('{} {}'))->toThrow(LegacySourceError::class, 'Değerden sonra beklenmeyen karakter (satır 1, sütun 4).');

    try {
        JsLiteral::parse("{\n\n  a: x}");
    } catch (LegacySourceError $error) {
        expect($error->sourceLine)->toBe(3)->and($error->sourceColumn)->toBe(6);
    }
})->group('TG-DB-12');
