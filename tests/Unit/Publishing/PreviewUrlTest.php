<?php

declare(strict_types=1);

use App\Domain\Publishing\PreviewUrl;

beforeEach(function (): void {
    $this->now = new DateTimeImmutable('2026-11-23 12:00:00', new DateTimeZone('UTC'));
    $this->preview = fn (string $key = 'gizli-anahtar'): PreviewUrl => new PreviewUrl($key, 'https://aykuttosun.test/', 30, fn (): DateTimeInterface => $this->now);
});

test('imzalı ve süreli adres üretir ve doğrular', function (): void {
    $url = ($this->preview)()->generate('makale', 42);

    expect($url)->toStartWith('https://aykuttosun.test/onizleme/makale/42?expires=')
        ->and($url)->toContain('&signature=')
        ->and(($this->preview)()->verifyUrl($url))->toBeTrue();
})->group('TG-APP-03');

test('süre dolunca adres geçersizdir', function (): void {
    $url = ($this->preview)()->generate('makale', 42);
    $this->now = $this->now->modify('+31 minutes');

    expect(($this->preview)()->verifyUrl($url))->toBeFalse();
})->group('TG-APP-03');

test('özel süre verilebilir', function (): void {
    $url = ($this->preview)()->generate('siir', 7, ttlMinutes: 5);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect((int) $query['expires'])->toBe($this->now->getTimestamp() + 300);
})->group('TG-APP-03');

test('değiştirilmiş adres, kimlik veya imza reddedilir', function (): void {
    $preview = ($this->preview)();
    $url = $preview->generate('makale', 42);
    parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

    expect($preview->verifyUrl(str_replace('/42?', '/43?', $url)))->toBeFalse()
        ->and($preview->verifyUrl(str_replace('/makale/', '/deneme/', $url)))->toBeFalse()
        ->and($preview->verify('makale', 42, (int) $query['expires'] + 60, $query['signature']))->toBeFalse()
        ->and($preview->verify('makale', 42, $query['expires'], 'bozuk'))->toBeFalse()
        ->and($preview->verify('makale', 42, null, $query['signature']))->toBeFalse()
        ->and($preview->verify('makale', 42, 'abc', $query['signature']))->toBeFalse()
        ->and($preview->verify('makale', '42', $query['expires'], $query['signature']))->toBeTrue()
        ->and($preview->verifyUrl('https://aykuttosun.test/makale/42'))->toBeFalse()
        ->and(($this->preview)('baska-anahtar')->verifyUrl($url))->toBeFalse();
})->group('TG-APP-03');

test('geçersiz parça ve boş anahtar kabul edilmez', function (): void {
    expect(fn () => ($this->preview)()->generate('makale/../x', 1))->toThrow(InvalidArgumentException::class)
        ->and(fn () => ($this->preview)()->generate('makale', 'a b'))->toThrow(InvalidArgumentException::class)
        ->and(fn (): PreviewUrl => new PreviewUrl(''))->toThrow(InvalidArgumentException::class);
})->group('TG-APP-03');

test('saat verilmezse sistem saati kullanılır', function (): void {
    $preview = new PreviewUrl('anahtar');

    expect($preview->verifyUrl($preview->generate('makale', 1)))->toBeTrue()
        ->and($preview->path('makale', 1))->toBe('/onizleme/makale/1');
})->group('TG-APP-03');
