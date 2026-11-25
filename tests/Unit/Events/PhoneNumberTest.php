<?php

declare(strict_types=1);

use App\Domain\Events\InvalidPhoneNumber;
use App\Domain\Events\PhoneNumber;

/*
| Telefon normalleştirici (TG §9.3 "Katılım talebi" unit: E.164; TG-APP-15, TG-DB-07). Yalnızca +90 555 000 00 0X
| test numaraları ve libphonenumber'ın örnek yabancı numaraları (TG-TST-06).
*/

test('farklı yazımlar aynı E.164 değerine iner (Türkiye varsayılan)', function (string $input): void {
    $number = PhoneNumber::parseMobile($input);

    expect($number->e164())->toBe('+905550000001')
        ->and($number->digits())->toBe('905550000001')
        ->and($number->regionCode())->toBe('TR')
        ->and($number->countryCode())->toBe(90)
        ->and($number->isMobile())->toBeTrue()
        ->and($number->international())->toBe('+90 555 000 00 01')
        ->and($number->national())->toBe('0555 000 00 01')
        ->and($number->masked())->toBe('+90********01')
        ->and($number->isTestNumber())->toBeTrue()
        ->and($number->equals(PhoneNumber::parse('+905550000001')))->toBeTrue();
})->with([
    '+90 555 000 00 01', '0555 000 00 01', '555 000 00 01', '5550000001', '+905550000001', '0090 555 000 0001',
    '(0555) 000-00-01', '0555.000.00.01',
])->group('TG-APP-15', 'TG-DB-07');

test('geçersiz numaralar TG §9.2 iletisiyle reddedilir', function (string $input): void {
    expect(fn (): PhoneNumber => PhoneNumber::parseMobile($input))->toThrow(InvalidPhoneNumber::class, 'Lütfen geçerli bir cep telefonu numarası girin.')
        ->and(PhoneNumber::isValid($input, mobile: true))->toBeFalse();
})->with([
    '12345', '+90 212 abc', '0000000000', '', '   ', '+90 555 000 00 01 +90', '90+5550000001',
    '+90 555 000 00 01 0000000000000000000', 'abc',
])->group('TG-APP-15');

test('sabit hat geçerli numaradır ama cep telefonu değildir', function (): void {
    $landline = PhoneNumber::parse('+90 212 000 00 00');

    expect($landline->e164())->toBe('+902120000000')
        ->and($landline->isMobile())->toBeFalse()
        ->and($landline->isTestNumber())->toBeFalse()
        ->and(PhoneNumber::isValid('+90 212 000 00 00'))->toBeTrue()
        ->and(PhoneNumber::isValid('+90 212 000 00 00', mobile: true))->toBeFalse()
        ->and(fn (): PhoneNumber => PhoneNumber::parseMobile('+90 212 000 00 00'))->toThrow(InvalidPhoneNumber::class, InvalidPhoneNumber::MOBILE_MESSAGE)
        ->and(fn (): PhoneNumber => PhoneNumber::parse('12345'))->toThrow(InvalidPhoneNumber::class, InvalidPhoneNumber::ANY_MESSAGE);
})->group('TG-APP-15');

test('yurt dışı numaralar ülke koduyla; cep/sabit ayrılamayan ülkede de kabul', function (): void {
    // libphonenumber'ın örnek numaraları (gerçek kişiye ait değil).
    expect(PhoneNumber::parseMobile('+44 7400 123456')->regionCode())->toBe('GB')
        ->and(PhoneNumber::parseMobile('+1 201 555 0123')->isMobile())->toBeTrue()
        ->and(PhoneNumber::parseMobile('+1 201 555 0123')->isTestNumber())->toBeFalse()
        ->and(PhoneNumber::tryParse(null))->toBeNull()
        ->and(PhoneNumber::tryParse('yok'))->toBeNull();
})->group('TG-APP-15');

test('istisna iletisi girilen numarayı içermez (TG-SEC-13)', function (): void {
    try {
        PhoneNumber::parseMobile('+90 212 000 00 00');
    } catch (InvalidPhoneNumber $exception) {
        expect($exception->getMessage())->not->toContain('212');
    }
})->group('TG-SEC-13');
