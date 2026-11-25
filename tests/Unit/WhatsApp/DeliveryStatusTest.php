<?php

declare(strict_types=1);

use App\Domain\WhatsApp\DeliveryKey;
use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\TemplateType;

/*
| İletim durumu geçişleri (TG-APP-18, TG §9.3) ve mükerrerlik anahtarı (TG-DB-08).
*/

test('altı durum Türkçe etiketlidir (bekliyor, sırada, gönderildi, iletildi, okundu, iletilemedi)', function (): void {
    expect(DeliveryStatus::options())->toBe([
        'pending' => 'Bekliyor',
        'queued' => 'Sırada',
        'sent' => 'Gönderildi',
        'delivered' => 'İletildi',
        'read' => 'Okundu',
        'failed' => 'İletilemedi',
    ]);

    foreach (DeliveryStatus::cases() as $status) {
        expect($status->getColor())->not->toBe('')
            ->and($status->getIcon())->toStartWith('heroicon-');
    }
})->group('TG-APP-18');

test('webhook durumu geri gitmez; sıra dışı bildirim yok sayılır', function (DeliveryStatus $current, DeliveryStatus $incoming, DeliveryStatus $expected): void {
    expect($current->afterWebhook($incoming))->toBe($expected);
})->with([
    'sırada → gönderildi' => [DeliveryStatus::Queued, DeliveryStatus::Sent, DeliveryStatus::Sent],
    'gönderildi → iletildi' => [DeliveryStatus::Sent, DeliveryStatus::Delivered, DeliveryStatus::Delivered],
    'iletildi → okundu' => [DeliveryStatus::Delivered, DeliveryStatus::Read, DeliveryStatus::Read],
    'gönderildi → okundu (iletildi atlandı)' => [DeliveryStatus::Sent, DeliveryStatus::Read, DeliveryStatus::Read],
    'okundu ← gecikmiş iletildi' => [DeliveryStatus::Read, DeliveryStatus::Delivered, DeliveryStatus::Read],
    'okundu ← gecikmiş gönderildi' => [DeliveryStatus::Read, DeliveryStatus::Sent, DeliveryStatus::Read],
    'iletildi ← gecikmiş gönderildi' => [DeliveryStatus::Delivered, DeliveryStatus::Sent, DeliveryStatus::Delivered],
    'gönderildi → iletilemedi' => [DeliveryStatus::Sent, DeliveryStatus::Failed, DeliveryStatus::Failed],
    'sırada → iletilemedi' => [DeliveryStatus::Queued, DeliveryStatus::Failed, DeliveryStatus::Failed],
    'iletildi sonra iletilemedi olmaz' => [DeliveryStatus::Delivered, DeliveryStatus::Failed, DeliveryStatus::Delivered],
    'okundu sonra iletilemedi olmaz' => [DeliveryStatus::Read, DeliveryStatus::Failed, DeliveryStatus::Read],
    'iletilemedi ← iletim kanıtı kazanır' => [DeliveryStatus::Failed, DeliveryStatus::Delivered, DeliveryStatus::Delivered],
    'iletilemedi ← gönderildi değişmez' => [DeliveryStatus::Failed, DeliveryStatus::Sent, DeliveryStatus::Failed],
    'aynı durum' => [DeliveryStatus::Delivered, DeliveryStatus::Delivered, DeliveryStatus::Delivered],
    'bekliyor → gönderildi' => [DeliveryStatus::Pending, DeliveryStatus::Sent, DeliveryStatus::Sent],
])->group('TG-APP-18');

test('webhook durum adları ve sınıflar', function (): void {
    expect(DeliveryStatus::fromWebhook('sent'))->toBe(DeliveryStatus::Sent)
        ->and(DeliveryStatus::fromWebhook('DELIVERED'))->toBe(DeliveryStatus::Delivered)
        ->and(DeliveryStatus::fromWebhook('read'))->toBe(DeliveryStatus::Read)
        ->and(DeliveryStatus::fromWebhook('failed'))->toBe(DeliveryStatus::Failed)
        ->and(DeliveryStatus::fromWebhook('deleted'))->toBeNull()
        ->and(DeliveryStatus::Sent->reachedMeta())->toBeTrue()
        ->and(DeliveryStatus::Queued->reachedMeta())->toBeFalse()
        ->and(DeliveryStatus::Failed->reachedMeta())->toBeFalse()
        ->and(DeliveryStatus::Read->isDelivered())->toBeTrue()
        ->and(DeliveryStatus::Sent->isDelivered())->toBeFalse()
        ->and(DeliveryStatus::Queued->isInFlight())->toBeTrue()
        ->and(DeliveryStatus::Sent->isInFlight())->toBeTrue()
        ->and(DeliveryStatus::Delivered->isInFlight())->toBeFalse();
})->group('TG-APP-18');

test('mükerrerlik anahtarı: başvuru + amaç + deneme grubu; yeniden gönderim sonraki grup', function (): void {
    $first = DeliveryKey::after(42, TemplateType::ZoomLink, null);
    $again = DeliveryKey::after(42, TemplateType::ZoomLink, 1);

    expect($first->toString())->toBe('42:zoom_link:1')
        ->and($first->toArray())->toBe(['event_registration_id' => 42, 'template_type' => 'zoom_link', 'attempt_group' => 1])
        ->and($again->attemptGroup)->toBe(2)
        ->and($first->next()->equals($again))->toBeTrue()
        ->and($first->equals(new DeliveryKey(42, TemplateType::Reminder)))->toBeFalse()
        ->and(fn (): DeliveryKey => new DeliveryKey(0, TemplateType::ZoomLink))->toThrow(InvalidArgumentException::class)
        ->and(fn (): DeliveryKey => new DeliveryKey(1, TemplateType::ZoomLink, 0))->toThrow(InvalidArgumentException::class);
})->group('TG-DB-08');
