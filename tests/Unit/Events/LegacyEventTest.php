<?php

declare(strict_types=1);

use App\Domain\Events\EventMedium;
use App\Domain\Events\LegacyEvent;
use Carbon\CarbonImmutable;

/*
| Eski sitenin etkinlikleri (database/legacy/data.js) kayıpsız taşınır (TG-DB-12 hazırlığı; D4 kullanır).
*/

test('gerçek data.js\'teki her etkinlik kayıpsız eşlenir ve geri çevrilir', function (): void {
    $legacy = LegacyEvent::fromDataJs((string) file_get_contents(dirname(__DIR__, 3).'/database/legacy/data.js'));

    expect($legacy)->toHaveCount(9);

    foreach ($legacy as $item) {
        $attributes = LegacyEvent::toAttributes($item);

        expect(LegacyEvent::toLegacy($attributes))->toBe($item)
            ->and($attributes['starts_at']->timezoneName)->toBe('UTC')
            ->and($attributes['medium'])->toBe(EventMedium::YouTube)
            ->and($attributes['registration_required'])->toBeFalse();
    }

    $first = LegacyEvent::toAttributes($legacy[0]);

    expect($first['starts_at']->toDateTimeString())->toBe('2026-11-25 19:00:00')
        ->and($first['ends_at']?->toDateTimeString())->toBe('2026-11-25 20:30:00')
        ->and($first['talk_series_slug'])->toBe('irfan')
        ->and($first['location'])->toBeNull();
});

test('bitişsiz, gece yarısını geçen ve tanınmayan yerli etkinlik', function (): void {
    $open = LegacyEvent::toAttributes(['tarih' => '2026-12-31', 'saat' => '23:30', 'title' => 'Yılbaşı Sohbeti', 'yer' => 'Zoom']);
    $overnight = LegacyEvent::toAttributes(['tarih' => '2026-12-31', 'saat' => '23:30', 'bitis' => '00:30', 'title' => 'Gece', 'yer' => 'Instagram Canlı', 'slug' => 'irfan']);

    expect($open['ends_at'])->toBeNull()
        ->and($open['medium'])->toBe(EventMedium::Zoom)
        ->and($open['talk_series_slug'])->toBeNull()
        ->and(LegacyEvent::toLegacy($open))->toBe(['tarih' => '2026-12-31', 'saat' => '23:30', 'title' => 'Yılbaşı Sohbeti', 'yer' => 'Zoom'])
        ->and($overnight['ends_at']?->toDateTimeString())->toBe('2026-12-31 21:30:00')
        ->and($overnight['location'])->toBe('Instagram Canlı')
        ->and(LegacyEvent::toLegacy($overnight)['bitis'])->toBe('00:30')
        ->and(LegacyEvent::toLegacy($overnight)['yer'])->toBe('Instagram Canlı');
});

test('eksik veya bozuk alan reddedilir; boş kaynak boş liste verir', function (array $item): void {
    expect(fn (): array => LegacyEvent::toAttributes($item))->toThrow(InvalidArgumentException::class);
})->with([
    'başlıksız' => [['tarih' => '2026-12-02', 'saat' => '22:00']],
    'saatsiz' => [['tarih' => '2026-12-02', 'title' => 'X']],
    'bozuk saat' => [['tarih' => '2026-12-02', 'saat' => '25:99', 'title' => 'X']],
    'bozuk tarih biçimi' => [['tarih' => '02.12.2026', 'saat' => '22:00', 'title' => 'X']],
    'olmayan gün' => [['tarih' => '2026-02-30', 'saat' => '22:00', 'title' => 'X']],
]);

test('kaynakta etkinlik yoksa boş liste', function (): void {
    expect(LegacyEvent::fromDataJs('yok'))->toBe([])
        ->and(LegacyEvent::fromDataJs('window.TD = {"site": {}};'))->toBe([])
        ->and(LegacyEvent::fromDataJs('window.TD = {"etkinlikler": [1, {"title": "x"}]};'))->toBe([['title' => 'x']]);
    expect(CarbonImmutable::now())->toBeInstanceOf(CarbonImmutable::class);
});
