<?php

declare(strict_types=1);

use App\Domain\Events\CalendarInvite;
use App\Domain\Events\EmailDeliveryStatus;
use App\Domain\Events\EmailDeliveryType;
use App\Domain\Events\EmailErrorSummary;
use Carbon\CarbonImmutable;

/*
| Hibrit e-posta alan sınıfları (#65): tür/durum enum'ları, kişisel veri içermeyen hata özeti ve .ics takvim daveti.
*/

test('e-posta gönderim türleri ve durumları Türkçe etiket, renk ve simge taşır', function (): void {
    expect(EmailDeliveryType::options())->toBe([
        'approval' => 'Başvuru Onayı',
        'reminder' => 'Hatırlatma',
        'schedule_change' => 'Saat Değişikliği',
        'cancellation' => 'Etkinlik İptali',
        'announcement' => 'Duyuru',
        'join_reset' => 'Giriş Hakkı Sıfırlama',
    ])
        ->and(array_map(static fn (EmailDeliveryType $t): string => $t->getColor(), EmailDeliveryType::cases()))->each->toBeString()
        ->and(array_map(static fn (EmailDeliveryType $t): string => $t->getIcon(), EmailDeliveryType::cases()))->each->toStartWith('heroicon-o-')
        ->and(EmailDeliveryStatus::options())->toBe([
            'queued' => 'Bekleyen',
            'sent' => 'Gönderildi',
            'failed' => 'Hata',
        ])
        ->and(array_map(static fn (EmailDeliveryStatus $s): string => $s->getColor(), EmailDeliveryStatus::cases()))->toBe(['warning', 'success', 'danger'])
        ->and(array_map(static fn (EmailDeliveryStatus $s): string => $s->getIcon(), EmailDeliveryStatus::cases()))->each->toStartWith('heroicon-o-');
});

test('hata özeti kişisel verileri (e-posta, telefon, gizli sorgu) maskeler ve uzun metni kısaltır', function (): void {
    $sanitized = EmailErrorSummary::sanitize('550 Failed to deliver to ayse.yilmaz@ornek.test (+90 555 000 00 01) via https://smtp.ornek.test/hook?token=gizli123');

    expect($sanitized)
        ->toContain('[eposta]')
        ->toContain('[telefon]')
        ->toContain('https://smtp.ornek.test/hook?[gizli]')
        ->not->toContain('ayse.yilmaz@ornek.test')
        ->not->toContain('555 000')
        ->not->toContain('gizli123')
        ->and(EmailErrorSummary::sanitize('   '))->toBe('E-posta gönderilemedi.')
        ->and(EmailErrorSummary::fromThrowable(new RuntimeException('SMTP zaman aşımı')))->toBe('SMTP zaman aşımı')
        ->and(mb_strlen(EmailErrorSummary::sanitize(str_repeat('a', 400))))->toBe(EmailErrorSummary::MAX_LENGTH);
})->group('TG-SEC-13');

test('takvim daveti (.ics) geçerli RFC 5545 üretir ve ham Zoom bilgisi içermez', function (): void {
    $ics = CalendarInvite::build(
        eventId: 42,
        title: 'Kelâm-ı Kadîm, Dersi; 1',
        startsAt: CarbonImmutable::parse('2026-12-02 19:00', 'UTC'),
        endsAt: CarbonImmutable::parse('2026-12-02 20:30', 'UTC'),
        location: 'Zoom',
        pageUrl: 'https://aykuttosun.org/etkinlikler/tevhidhane/kelam-i-kadim',
        note: "Derse 5 dakika önce geliniz.\nKamera açık olsun.",
        now: CarbonImmutable::parse('2026-11-25 10:00', 'UTC'),
    );

    expect($ics)
        ->toContain("BEGIN:VCALENDAR\r\n")
        ->toContain("UID:etkinlik-42@aykuttosun.org\r\n")
        ->toContain("DTSTART:20261202T190000Z\r\n")
        ->toContain("DTEND:20261202T203000Z\r\n")
        ->toContain("SUMMARY:Kelâm-ı Kadîm\\, Dersi\\; 1\r\n")
        ->toContain("URL:https://aykuttosun.org/etkinlikler/tevhidhane/kelam-i-kadim\r\n")
        ->toContain('Derse 5 dakika önce geliniz.\nKamera açık olsun.')
        ->toContain("END:VCALENDAR\r\n")
        ->not->toContain('zoom.us');
})->group('TG-APP-14');
