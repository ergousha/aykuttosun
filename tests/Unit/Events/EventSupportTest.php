<?php

declare(strict_types=1);

use App\Domain\Events\EventSettings;
use App\Domain\Events\EventTimeLabel;
use App\Domain\Events\MessagingBlock;
use App\Domain\Events\MessagingEligibility;
use App\Domain\Events\ParticipantRetention;
use App\Domain\Events\ZoomAccess;
use App\Domain\WhatsApp\WhatsAppSettings;
use Carbon\CarbonImmutable;

/*
| Mesaj kapısı kuralı (TG-SEC-14), saklama süresi (TG-SEC-15), eski sitenin tarih gösterimi, ayar anahtarları.
*/

test('mesaj gönderilebilmesi için rıza, numara ve engelsizlik gerekir', function (): void {
    expect(MessagingEligibility::check(hasPhone: true, anonymized: false, hasConsent: true, consentWithdrawn: false, blocked: false))->toBeNull()
        ->and(MessagingEligibility::check(true, false, false, false, false))->toBe(MessagingBlock::NoConsent)
        ->and(MessagingEligibility::check(true, false, true, true, false))->toBe(MessagingBlock::ConsentWithdrawn)
        ->and(MessagingEligibility::check(true, false, true, false, true))->toBe(MessagingBlock::Blocked)
        ->and(MessagingEligibility::check(false, false, true, false, false))->toBe(MessagingBlock::NoPhone)
        ->and(MessagingEligibility::check(false, true, true, false, false))->toBe(MessagingBlock::Anonymized)
        ->and(array_map(static fn (MessagingBlock $b): string => $b->message(), MessagingBlock::cases()))->each->toEndWith('.');
})->group('TG-SEC-14');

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

test('ayar anahtarları: etkinlik varsayılanları ve WhatsApp (şifreli anahtarlar, ortama göre grafik adresi)', function (): void {
    expect(EventSettings::DEFAULTS)->toHaveKeys(['events.default_capacity', 'events.default_approval_mode', 'events.empty_message', 'events.info_text', 'events.privacy_page_slug', 'participants.anonymize_after_months'])
        ->and(EventSettings::DEFAULTS['events.empty_message'])->toBe('Şu an planlanmış etkinlik yok.')
        ->and(WhatsAppSettings::DEFAULTS[WhatsAppSettings::ENABLED])->toBeFalse()
        ->and(WhatsAppSettings::ENCRYPTED)->toBe(['whatsapp.access_token', 'whatsapp.app_secret', 'whatsapp.webhook_verify_token'])
        ->and(WhatsAppSettings::graphBaseUrlFor('production'))->toBe('https://graph.facebook.com')
        ->and(WhatsAppSettings::graphBaseUrlFor('staging'))->toBe('http://whatsapp-mock:8090')
        ->and(WhatsAppSettings::graphBaseUrlFor('local'))->toBe('http://whatsapp-mock:8090');
})->group('TG-CFG-09', 'TG-CFG-10');
