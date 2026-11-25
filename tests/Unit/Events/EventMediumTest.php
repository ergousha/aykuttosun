<?php

declare(strict_types=1);

use App\Domain\Events\EventMedium;
use App\Domain\Events\RegistrationRule;

/*
| Mecra kuralları (İG §4.7.1, TG-APP-14; docs/kararlar.md K-D0-01).
*/

test('mecraların kayıt, bağlantı ve yer kuralları', function (): void {
    expect(EventMedium::options())->toBe(['youtube' => 'YouTube', 'zoom' => 'Zoom', 'in_person' => 'Yüz Yüze', 'other' => 'Diğer'])
        ->and(EventMedium::YouTube->registrationRule())->toBe(RegistrationRule::Never)
        ->and(EventMedium::Zoom->registrationRule())->toBe(RegistrationRule::Always)
        ->and(EventMedium::InPerson->registrationRule())->toBe(RegistrationRule::Optional)
        ->and(EventMedium::Other->registrationRule())->toBe(RegistrationRule::Optional)
        ->and(array_map(static fn (EventMedium $m): bool => $m->hasPrivateJoinDetails(), EventMedium::cases()))->toBe([false, true, false, false])
        ->and(array_map(static fn (EventMedium $m): bool => $m->allowsPublicUrl(), EventMedium::cases()))->toBe([true, false, false, true])
        ->and(array_map(static fn (EventMedium $m): bool => $m->requiresLocation(), EventMedium::cases()))->toBe([false, false, true, false])
        ->and(array_map(static fn (EventMedium $m): string => $m->getIcon(), EventMedium::cases()))->each->toStartWith('heroicon-o-');
})->group('TG-APP-14');

test('kayıt kuralı editörün seçimini mecraya göre düzeltir', function (): void {
    expect(RegistrationRule::Never->resolve(true))->toBeFalse()
        ->and(RegistrationRule::Always->resolve(false))->toBeTrue()
        ->and(RegistrationRule::Optional->resolve(true))->toBeTrue()
        ->and(RegistrationRule::Optional->resolve(false))->toBeFalse();
});

test('ziyaretçiye gösterilen mecra adı', function (): void {
    expect(EventMedium::Other->displayName('Instagram Canlı'))->toBe('Instagram Canlı')
        ->and(EventMedium::Other->displayName('  '))->toBe('Diğer')
        ->and(EventMedium::YouTube->displayName('yok sayılır'))->toBe('YouTube');
});

test('izleme bağlantısı: yalnızca https; YouTube\'da YouTube alan adı; Zoom ve yüz yüzede hiç', function (EventMedium $medium, string $url, bool $valid): void {
    expect($medium->acceptsPublicUrl($url))->toBe($valid);
})->with([
    'youtube watch' => [EventMedium::YouTube, 'https://www.youtube.com/watch?v=abc', true],
    'youtu.be' => [EventMedium::YouTube, 'https://youtu.be/abc', true],
    'youtube http' => [EventMedium::YouTube, 'http://www.youtube.com/watch?v=abc', false],
    'youtube başka alan' => [EventMedium::YouTube, 'https://youtube.com.evil.test/x', false],
    'diğer https' => [EventMedium::Other, 'https://www.instagram.com/aykuttosun/live', true],
    'diğer javascript' => [EventMedium::Other, 'javascript:alert(1)', false],
    'kullanıcı adlı' => [EventMedium::Other, 'https://user:pass@example.test', false],
    'portlu' => [EventMedium::Other, 'https://example.test:8443/x', false],
    'boşluklu' => [EventMedium::Other, 'https://example.test/a b', false],
    'boş' => [EventMedium::Other, '', false],
    'hostsuz' => [EventMedium::Other, 'https:///yol', false],
    'zoom herkese açık olamaz' => [EventMedium::Zoom, 'https://us02web.zoom.us/j/1', false],
    'yüz yüze' => [EventMedium::InPerson, 'https://maps.example.test', false],
])->group('TG-APP-14');

test('Zoom bağlantısı yalnızca https zoom.us / zoom.com (alt alan adları dahil)', function (string $url, bool $valid): void {
    expect(EventMedium::isValidZoomUrl($url))->toBe($valid);
})->with([
    ['https://us02web.zoom.us/j/81234567890?pwd=abc', true],
    ['https://zoom.us/j/81234567890', true],
    ['https://app.zoom.com/j/1', true],
    ['http://zoom.us/j/1', false],
    ['https://zoom.us.evil.test/j/1', false],
    ['https://notzoom.us/j/1', false],
    ['zoom.us/j/1', false],
]);

test('eski sitenin "yer" alanı mecraya çevrilir', function (string $place, EventMedium $medium): void {
    expect(EventMedium::fromLegacy($place))->toBe($medium);
})->with([
    ['YouTube', EventMedium::YouTube],
    [' youtube ', EventMedium::YouTube],
    ['Zoom', EventMedium::Zoom],
    ['Yüz yüze', EventMedium::InPerson],
    ['Konya Kültür Merkezi Salonu', EventMedium::InPerson],
    ['Instagram Canlı', EventMedium::Other],
]);
