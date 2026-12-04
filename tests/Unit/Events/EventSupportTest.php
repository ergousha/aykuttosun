<?php

declare(strict_types=1);

use App\Domain\Events\EventSettings;
use App\Domain\Events\EventTimeLabel;
use App\Domain\Events\ParticipantRetention;
use App\Domain\Events\ZoomAccess;
use Carbon\CarbonImmutable;

/*
| Saklama süresi (TG-SEC-15), eski sitenin tarih gösterimi, Zoom gizliliği ve etkinlik ayar anahtarları.
*/

test('anonimleştirme sınırı: son etkinlikten N ay; en az 1 ay; ayar yoksa 12', function (): void {
    $now = CarbonImmutable::parse('2026-11-25 10:00', 'UTC');

    expect(ParticipantRetention::cutoff($now, 12)->toDateTimeString())->toBe('2025-11-25 10:00:00')
        ->and(ParticipantRetention::cutoff($now, 0)->toDateTimeString())->toBe('2026-10-25 10:00:00')
        ->and(ParticipantRetention::months('6'))->toBe(6)
        ->and(ParticipantRetention::months(0))->toBe(1)
        ->and(ParticipantRetention::months(null))->toBe(12)
        ->and(ParticipantRetention::isDue(CarbonImmutable::parse('2025-11-25 09:59', 'UTC'), $now, 12))->toBeTrue()
        ->and(ParticipantRetention::isDue(CarbonImmutable::parse('2025-11-25 10:00', 'UTC'), $now, 12))->toBeFalse()
        ->and(ParticipantRetention::isDue(null, $now, 12))->toBeTrue();
})->group('TG-SEC-15');

test('tarih eski sitedeki gibi İstanbul saatiyle gösterilir', function (): void {
    $label = new EventTimeLabel(CarbonImmutable::parse('2026-11-25 19:00', 'UTC'), CarbonImmutable::parse('2026-11-25 20:30', 'UTC'), 'Europe/Istanbul');
    $open = new EventTimeLabel(CarbonImmutable::parse('2027-01-03 07:00', 'UTC'), null, 'Europe/Istanbul');

    expect($label->day())->toBe('25')
        ->and($label->monthYear())->toBe('Kas 2026')
        ->and($label->weekday())->toBe('Çarşamba')
        ->and($label->timeRange())->toBe('22:00–23:30')
        ->and($label->longDate())->toBe('25 Kasım 2026 Çarşamba')
        ->and($label->summary('YouTube'))->toBe('Çarşamba · 22:00–23:30 · YouTube')
        ->and($open->timeRange())->toBe('10:00')
        ->and($open->monthYear())->toBe('Oca 2027')
        ->and($open->weekday())->toBe('Pazar');
});

test('Zoom bilgileri hata ayıklama çıktısında görünmez', function (): void {
    $access = new ZoomAccess('https://zoom.us/j/1', '1', 'gizli-parola');

    expect(print_r($access, true))->not->toContain('gizli-parola')->not->toContain('zoom.us')
        ->and($access->passcode)->toBe('gizli-parola');
})->group('TG-APP-14');

test('ayar anahtarları: etkinlik varsayılanları tanımlıdır', function (): void {
    expect(EventSettings::DEFAULTS)->toHaveKeys(['events.default_approval_mode', 'events.reminder_minutes', 'events.empty_message', 'events.info_text', 'events.privacy_page_slug', 'participants.anonymize_after_months'])
        ->and(EventSettings::DEFAULTS)->not->toHaveKey('events.default_capacity')
        ->and(EventSettings::DEFAULTS['events.reminder_minutes'])->toBe(60)
        ->and(EventSettings::DEFAULTS['events.empty_message'])->toBe('Şu an planlanmış etkinlik yok.');
})->group('TG-CFG-09', 'TG-CFG-10');
