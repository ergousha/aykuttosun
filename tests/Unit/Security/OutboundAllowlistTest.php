<?php

declare(strict_types=1);

use App\Exceptions\OutboundRequestBlocked;
use App\Support\Http\OutboundAllowlist;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Uri;

test('izin listesi ana makine, alt alan adı ve köken biçimlerini eşler', function (string $url, bool $allowed): void {
    $allowlist = new OutboundAllowlist(['api.pwnedpasswords.com', '*.example.com', 'http://whatsapp-mock:8090']);

    expect($allowlist->allows(new Uri($url)))->toBe($allowed);
})->with([
    ['https://api.pwnedpasswords.com/range/ABCDE', true],
    ['https://API.PWNEDPASSWORDS.COM/range/ABCDE', true],
    ['http://api.pwnedpasswords.com/range/ABCDE', false],
    ['https://api.pwnedpasswords.com:8443/range', false],
    ['https://evil-api.pwnedpasswords.com.attacker.test/', false],
    ['https://cdn.example.com/a', true],
    ['https://example.com/a', false],
    ['https://example.com.attacker.test/a', false],
    ['http://whatsapp-mock:8090/v1/messages', true],
    ['http://whatsapp-mock:8091/v1/messages', false],
    ['https://whatsapp-mock:8090/v1/messages', false],
    ['https://169.254.169.254/latest/meta-data', false],
])->group('TG-SEC-01', 'TG-SEC-16');

test('izinsiz adrese giden istek işleyiciye ulaşmadan engellenir', function (): void {
    $reached = false;
    $handler = (new OutboundAllowlist(['api.pwnedpasswords.com']))(function () use (&$reached): string {
        $reached = true;

        return 'yanıt';
    });

    expect($handler(new Request('GET', 'https://api.pwnedpasswords.com/range/ABCDE'), []))->toBe('yanıt')
        ->and(fn () => $handler(new Request('GET', 'https://attacker.test/?token=gizli'), []))
        ->toThrow(OutboundRequestBlocked::class, 'https://attacker.test/');
})->group('TG-SEC-01', 'TG-SEC-16');
