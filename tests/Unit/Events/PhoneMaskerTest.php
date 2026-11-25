<?php

declare(strict_types=1);

use App\Domain\Events\PhoneMasker;

/*
| Günlükte telefon maskeleme (TG-SEC-13; docs/kararlar.md K-D0-06).
*/

test('tek numara: ilk iki ve son iki rakam görünür', function (string $input, string $masked): void {
    expect(PhoneMasker::mask($input))->toBe($masked);
})->with([
    ['+905550000001', '+90********01'],
    ['05550000001', '05*******01'],
    ['+90 555 000 00 01', '+90********01'],
    ['1234', '****'],
    ['', ''],
])->group('TG-SEC-13');

test('serbest metindeki numaralar maskelenir, diğer sayılar korunur', function (string $text, string $expected): void {
    expect(PhoneMasker::maskText($text))->toBe($expected);
})->with([
    'e164' => ['Gönderildi: +905550000001.', 'Gönderildi: +90********01.'],
    'ayraçlı e164' => ['alıcı +90 555 000 00 02', 'alıcı +90********02'],
    'yabancı' => ['to=+447400123456', 'to=+44********56'],
    'wa_id' => ['{"wa_id":"905550000003"}', '{"wa_id":"90********03"}'],
    '00 önekli' => ['0090 555 000 00 04', '00**********04'],
    'ülke içi' => ['tel: 0555 000 00 05 ve 5550000006', 'tel: 05*******05 ve 55******06'],
    'sql bağı' => ["Duplicate entry '12-+905550000007' for key", "Duplicate entry '12-+90********07' for key"],
    'tarih ve kimlikler' => ['2026-11-25 22:00:00 #12345 süre 5242880 bayt', '2026-11-25 22:00:00 #12345 süre 5242880 bayt'],
    'numarasız' => ['Hiç numara yok.', 'Hiç numara yok.'],
])->group('TG-SEC-13');

test('maskeli metin yeniden maskelenince değişmez', function (): void {
    $once = PhoneMasker::maskText('+905550000001 / 05550000002 / 905550000003');

    expect(PhoneMasker::maskText($once))->toBe($once)
        ->and($once)->not->toMatch('/\d{5}/');
})->group('TG-SEC-13');

test('geçersiz UTF-8 içeren satır silinmez', function (): void {
    $line = "bozuk \xC3\x28 bayt +905550000001";

    expect(PhoneMasker::maskText($line))->toBe("bozuk \xC3\x28 bayt +90********01");
})->group('TG-SEC-13');
