<?php

declare(strict_types=1);

use App\Domain\Events\MessagingBlock;
use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\MessagingSummary;
use App\Domain\WhatsApp\SendAudience;
use App\Domain\WhatsApp\SendStatus;
use App\Domain\WhatsApp\SendTiming;
use App\Domain\WhatsApp\SkipReason;
use App\Domain\WhatsApp\TemplateCategory;
use App\Domain\WhatsApp\WhatsAppSettings;
use Carbon\CarbonImmutable;

/*
| Gönderim kuralları: alıcı kümeleri, zamanlama, etkinlik özeti, atlanma nedenleri, ortama göre dış adres
| (TG-APP-17, İG §4.7.4–4.7.5, TG-CFG-10, TG-SEC-16).
*/

test('yalnızca "İletilemeyenler" ve bilinçli yeniden gönderim yeni deneme grubu açar', function (): void {
    expect(SendAudience::Failed->opensNewAttempt(false))->toBeTrue()
        ->and(SendAudience::Approved->opensNewAttempt(false))->toBeFalse()
        ->and(SendAudience::Approved->opensNewAttempt(true))->toBeTrue()
        ->and(SendAudience::Selected->opensNewAttempt(true))->toBeTrue()
        ->and(SendAudience::Unsent->opensNewAttempt(true))->toBeFalse();

    foreach ([...SendAudience::cases(), ...SendStatus::cases(), ...TemplateCategory::cases()] as $case) {
        expect($case->getLabel())->not->toBe('');
    }

    expect(SendStatus::Scheduled->getColor())->toBe('warning');
})->group('TG-APP-17', 'TG-DB-08');

test('zamanlama: etkinlikten N dakika önce; geçmiş an ve aralık dışı süre reddedilir', function (): void {
    $start = CarbonImmutable::parse('2026-12-02 18:00:00', 'UTC');
    $now = CarbonImmutable::parse('2026-12-02 16:30:00', 'UTC');

    expect(SendTiming::beforeStart($start, 60)->toDateTimeString())->toBe('2026-12-02 17:00:00')
        ->and(SendTiming::beforeStart($start, -5)->toDateTimeString())->toBe('2026-12-02 18:00:00')
        ->and(SendTiming::problem(SendTiming::beforeStart($start, 60), $now))->toBeNull()
        ->and(SendTiming::problem(SendTiming::beforeStart($start, 120), $now))->toContain('geçmişte')
        ->and(SendTiming::offsetProblem(30))->toBeNull()
        ->and(SendTiming::offsetProblem(-1))->not->toBeNull()
        ->and(SendTiming::offsetProblem(SendTiming::MAX_OFFSET_MINUTES + 1))->not->toBeNull();
})->group('TG-APP-17');

test('etkinlik sonu özeti: iletilen = iletildi + okundu; sonucu beklenen; oran', function (): void {
    $summary = new MessagingSummary(12, 8, ['delivered' => 3, 'read' => 2, 'failed' => 1, 'queued' => 1, 'sent' => 1], 0);

    expect($summary->delivered())->toBe(5)
        ->and($summary->read())->toBe(2)
        ->and($summary->failed())->toBe(1)
        ->and($summary->inProgress())->toBe(2)
        ->and($summary->notSent())->toBe(0)
        ->and($summary->count(DeliveryStatus::Pending))->toBe(0)
        ->and($summary->deliveryRate())->toBe(63)
        ->and(new MessagingSummary(0, 0, [], 0)->deliveryRate())->toBeNull();
})->group('TG-APP-18');

test('atlanma nedenleri D0 mesaj kapısının nedenlerini kapsar ve Türkçe özetlenir', function (): void {
    foreach (MessagingBlock::cases() as $block) {
        expect(SkipReason::fromBlock($block)->label())->not->toBe('');
    }

    expect(SkipReason::describe(['no_consent' => 2, 'already_sent' => 3, 'bilinmeyen' => 4, 'blocked' => 0]))
        ->toBe('2 kişi açık rızası yok, 3 kişi daha önce gönderilmiş')
        ->and(SkipReason::PreviouslyFailed->label())->toContain('Yeniden Gönder');
})->group('TG-SEC-14');

test('dış HTTP izin listesi: üretimde yalnızca Meta, yerel/testte yalnızca taklit, hazırlıkta hiçbiri', function (): void {
    expect(WhatsAppSettings::outboundHostsFor('production'))->toBe(['graph.facebook.com'])
        ->and(WhatsAppSettings::outboundHostsFor('local'))->toBe(['http://whatsapp-mock:8090'])
        ->and(WhatsAppSettings::outboundHostsFor('testing'))->toBe(['http://whatsapp-mock:8090'])
        ->and(WhatsAppSettings::outboundHostsFor('staging'))->toBe([])
        ->and(WhatsAppSettings::graphBaseUrlFor('staging'))->toBe(WhatsAppSettings::MOCK_GRAPH_BASE_URL);
})->group('TG-SEC-16', 'TG-CFG-10');
