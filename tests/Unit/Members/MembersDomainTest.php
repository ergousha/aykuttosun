<?php

declare(strict_types=1);

use App\Domain\Members\InvalidMemberEmail;
use App\Domain\Members\MemberEmail;
use App\Domain\Members\MemberRedirect;
use App\Domain\Members\MemberStatus;
use App\Domain\Members\RecoveryCodes;
use App\Domain\Members\Totp;

test('MemberEmail adresi küçük harfe normalleştirir ve geçersiz girdileri reddeder', function (): void {
    $email = MemberEmail::parse('  Ayse.Yilmaz@Ornek.TEST  ');

    expect($email->value())->toBe('ayse.yilmaz@ornek.test')
        ->and((string) $email)->toBe('ayse.yilmaz@ornek.test')
        ->and($email->equals(MemberEmail::parse('ayse.yilmaz@ornek.test')))->toBeTrue()
        ->and(MemberEmail::tryParse('  '))->toBeNull()
        ->and(MemberEmail::tryParse(null))->toBeNull()
        ->and(MemberEmail::tryParse('gecersiz-adres'))->toBeNull()
        ->and(fn (): MemberEmail => MemberEmail::parse('gecersiz'))->toThrow(InvalidMemberEmail::class)
        ->and(fn (): MemberEmail => MemberEmail::parse(str_repeat('a', 185).'@ornek.test'))->toThrow(InvalidMemberEmail::class);
})->group('TG-TST-02');

test('MemberStatus tüm durumlar için Türkçe etiket ve renk verir', function (): void {
    expect(MemberStatus::Active->getLabel())->toBe('Etkin')
        ->and(MemberStatus::Active->getColor())->toBe('success')
        ->and(MemberStatus::Blocked->getLabel())->toBe('Engelli')
        ->and(MemberStatus::Blocked->getColor())->toBe('danger')
        ->and(MemberStatus::Inactive->getLabel())->toBe('Pasif')
        ->and(MemberStatus::Inactive->getColor())->toBe('warning')
        ->and(MemberStatus::Anonymized->getLabel())->toBe('Anonimleştirildi')
        ->and(MemberStatus::Anonymized->getColor())->toBe('gray');
})->group('TG-TST-02');

test('Totp RFC 6238 vektörüyle eşleşir, zaman penceresini doğrular ve URI üretir', function (): void {
    // RFC 6238 Appendix B (SHA-1): secret = "12345678901234567890" (Base32: GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ)
    $rfcSecret = Totp::base32Encode('12345678901234567890');
    expect($rfcSecret)->toBe('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ')
        ->and(Totp::base32Decode($rfcSecret))->toBe('12345678901234567890')
        // T=59 → 8 haneli RFC vektörü 94287082 → son 6 hane: 287082
        ->and(Totp::codeAt($rfcSecret, 59))->toBe('287082')
        ->and(Totp::verify($rfcSecret, '287082', 59))->toBeTrue()
        ->and(Totp::verify($rfcSecret, '287 082', 59))->toBeTrue()
        ->and(Totp::verify($rfcSecret, '287082', 89, window: 1))->toBeTrue()
        ->and(Totp::verify($rfcSecret, '287082', 150, window: 1))->toBeFalse()
        ->and(Totp::verify($rfcSecret, '12345', 59))->toBeFalse()
        ->and(Totp::verify('!!!', '287082', 59))->toBeFalse();

    $secret = Totp::generateSecret();
    $uri = Totp::provisioningUri('Aykut Tosun', 'uye@ornek.test', $secret);

    expect(strlen($secret))->toBe(32)
        ->and(Totp::formatSecretForDisplay($secret))->toMatch('/^[A-Z2-7]{4}( [A-Z2-7]{4}){7}$/')
        ->and($uri)->toStartWith('otpauth://totp/Aykut%20Tosun:uye%40ornek.test?')
        ->toContain('secret='.$secret)
        ->toContain('issuer=Aykut%20Tosun')
        ->toContain('digits=6')
        ->toContain('period=30')
        ->and(fn (): string => Totp::generateSecret(8))->toThrow(InvalidArgumentException::class)
        ->and(fn (): string => Totp::base32Decode(''))->toThrow(InvalidArgumentException::class)
        ->and(fn (): string => Totp::base32Decode('INVALID!'))->toThrow(InvalidArgumentException::class);
})->group('TG-SEC-05', 'TG-TST-02');

test('RecoveryCodes tek kullanımlık kodlar üretir ve tüketir', function (): void {
    $codes = RecoveryCodes::generate();

    expect($codes)->toHaveCount(RecoveryCodes::DEFAULT_COUNT)
        ->and(array_unique($codes))->toHaveCount(RecoveryCodes::DEFAULT_COUNT);

    foreach ($codes as $code) {
        expect($code)->toMatch('/^[A-HJ-NP-Z2-9]{4}-[A-HJ-NP-Z2-9]{4}$/');
    }

    $first = $codes[0];
    $remaining = RecoveryCodes::consume($codes, strtolower(str_replace('-', ' ', $first)));

    expect($remaining)->toHaveCount(RecoveryCodes::DEFAULT_COUNT - 1)
        ->and($remaining)->not->toContain($first)
        ->and(RecoveryCodes::consume($remaining ?? [], $first))->toBeNull()
        ->and(RecoveryCodes::consume($codes, ''))->toBeNull()
        ->and(RecoveryCodes::normalize('abcd'))->toBe('ABCD');
})->group('TG-SEC-05', 'TG-TST-02');

test('MemberRedirect yalnızca güvenli yerel yollara izin verir', function (): void {
    expect(MemberRedirect::sanitize('/etkinlikler/tevhidhane'))->toBe('/etkinlikler/tevhidhane')
        ->and(MemberRedirect::sanitize('/hesabim?sekme=1'))->toBe('/hesabim?sekme=1')
        ->and(MemberRedirect::sanitize(null, '/hesabim'))->toBe('/hesabim')
        ->and(MemberRedirect::sanitize('', '/hesabim'))->toBe('/hesabim')
        ->and(MemberRedirect::sanitize('https://saldirgan.test/x', '/hesabim'))->toBe('/hesabim')
        ->and(MemberRedirect::sanitize('//saldirgan.test/x', '/hesabim'))->toBe('/hesabim')
        ->and(MemberRedirect::sanitize('/\\saldirgan.test', '/hesabim'))->toBe('/hesabim')
        ->and(MemberRedirect::sanitize("/hesabim\r\nSet-Cookie: x", '/hesabim'))->toBe('/hesabim')
        ->and(MemberRedirect::sanitize('/panel', '/hesabim'))->toBe('/hesabim')
        ->and(MemberRedirect::sanitize('/panel/users', '/hesabim'))->toBe('/hesabim')
        ->and(MemberRedirect::sanitize('/giris', '/hesabim'))->toBe('/hesabim')
        ->and(MemberRedirect::sanitize('/cikis', '/hesabim'))->toBe('/hesabim');
})->group('TG-TST-02');
