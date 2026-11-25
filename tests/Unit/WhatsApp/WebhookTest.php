<?php

declare(strict_types=1);

use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\StatusUpdate;
use App\Domain\WhatsApp\WebhookPayload;
use App\Domain\WhatsApp\WebhookSignature;

/*
| Webhook imza doğrulayıcı (TG-SEC-16, TG §9.3) ve durum bildirimi ayrıştırıcı (TG-APP-18).
*/

const WEBHOOK_SECRET = 'sahte-uygulama-sirri';

test('X-Hub-Signature-256: ham gövdenin HMAC-SHA256\'sı doğrulanır', function (): void {
    $body = '{"object":"whatsapp_business_account","entry":[]}';
    $signature = WebhookSignature::sign($body, WEBHOOK_SECRET);

    expect($signature)->toBe('sha256='.hash_hmac('sha256', $body, WEBHOOK_SECRET))
        ->and(WebhookSignature::verify($body, $signature, WEBHOOK_SECRET))->toBeTrue()
        ->and(WebhookSignature::verify($body, strtoupper($signature), WEBHOOK_SECRET))->toBeTrue()
        ->and(WebhookSignature::verify($body, '  '.$signature.' ', WEBHOOK_SECRET))->toBeTrue();
})->group('TG-SEC-16');

test('imza eksik, yanlış, başka sırla veya değiştirilmiş gövdeyle reddedilir', function (?string $header, string $body, string $secret): void {
    expect(WebhookSignature::verify($body, $header, $secret))->toBeFalse();
})->with([
    'başlık yok' => [null, '{}', WEBHOOK_SECRET],
    'boş başlık' => ['', '{}', WEBHOOK_SECRET],
    'önek yok' => [hash_hmac('sha256', '{}', WEBHOOK_SECRET), '{}', WEBHOOK_SECRET],
    'sha1 öneki' => ['sha1='.hash_hmac('sha1', '{}', WEBHOOK_SECRET), '{}', WEBHOOK_SECRET],
    'kısa özet' => ['sha256=abc', '{}', WEBHOOK_SECRET],
    'başka sır' => [WebhookSignature::sign('{}', 'baska-sir'), '{}', WEBHOOK_SECRET],
    'gövde değişmiş (tekrar oynatma)' => [WebhookSignature::sign('{"a":1}', WEBHOOK_SECRET), '{"a":2}', WEBHOOK_SECRET],
    'gövdeye boşluk eklenmiş' => [WebhookSignature::sign('{"a":1}', WEBHOOK_SECRET), '{"a": 1}', WEBHOOK_SECRET],
    'sır tanımlı değil' => [WebhookSignature::sign('{}', ''), '{}', ''],
])->group('TG-SEC-16');

/**
 * @param  list<array<string, mixed>>  $statuses
 * @return array<string, mixed>
 */
function statusPayload(array $statuses): array
{
    return [
        'object' => 'whatsapp_business_account',
        'entry' => [[
            'id' => '100000000000002',
            'changes' => [[
                'field' => 'messages',
                'value' => [
                    'messaging_product' => 'whatsapp',
                    'metadata' => ['display_phone_number' => '905550000000', 'phone_number_id' => '100000000000001'],
                    'statuses' => $statuses,
                ],
            ]],
        ]],
    ];
}

test('durum bildirimleri ayrıştırılır: wamid, durum, zaman, hata ve geri çağrı verisi; numara alınmaz', function (): void {
    $updates = WebhookPayload::statuses(statusPayload([
        ['id' => 'wamid.A', 'status' => 'delivered', 'timestamp' => '1795000000', 'recipient_id' => '905550000001', 'biz_opaque_callback_data' => 'delivery:7'],
        ['id' => 'wamid.B', 'status' => 'failed', 'timestamp' => '1795000060', 'recipient_id' => '905550000009', 'errors' => [[
            'code' => 131026, 'title' => 'Message undeliverable', 'message' => 'Message undeliverable', 'error_data' => ['details' => 'Alıcı +905550000009 WhatsApp kullanmıyor'],
        ]]],
        ['id' => 'wamid.C', 'status' => 'deleted', 'timestamp' => '1795000100'],
        ['status' => 'sent'],
        'bozuk',
    ]));

    expect($updates)->toHaveCount(3)
        ->and($updates[0]->wamid)->toBe('wamid.A')
        ->and($updates[0]->status)->toBe(DeliveryStatus::Delivered)
        ->and($updates[0]->occurredAt?->getTimestamp())->toBe(1795000000)
        ->and($updates[0]->deliveryId())->toBe(7)
        ->and($updates[1]->status)->toBe(DeliveryStatus::Failed)
        ->and($updates[1]->error?->code)->toBe(131026)
        ->and($updates[1]->error?->maskedDetail())->toBe('Alıcı +90********09 WhatsApp kullanmıyor')
        ->and($updates[1]->deliveryId())->toBeNull()
        ->and($updates[2]->status)->toBeNull()
        ->and(serialize($updates))->not->toContain('905550000001');
})->group('TG-APP-18', 'TG-SEC-13');

test('başka nesne türü veya bozuk gövde durum üretmez', function (mixed $payload): void {
    expect(WebhookPayload::statuses($payload))->toBe([]);
})->with([
    'başka nesne' => [['object' => 'page', 'entry' => []]],
    'entry yok' => [['object' => 'whatsapp_business_account']],
    'yalnızca gelen mesaj' => [['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [['from' => '905550000001', 'text' => ['body' => 'Merhaba']]]]]]]]]],
])->group('TG-APP-18');

test('idempotentlik anahtarı aynı bildirim için aynı, farklı durum veya hata için farklıdır', function (): void {
    $delivered = new StatusUpdate('wamid.A', 'delivered', DeliveryStatus::Delivered, null);
    $again = new StatusUpdate('wamid.A', 'DELIVERED', DeliveryStatus::Delivered, null);
    $read = new StatusUpdate('wamid.A', 'read', DeliveryStatus::Read, null);

    expect($delivered->eventKey())->toBe($again->eventKey())
        ->and($delivered->eventKey())->not->toBe($read->eventKey())
        ->and(strlen($delivered->eventKey()))->toBe(64)
        ->and(StatusUpdate::callbackDataFor(12))->toBe('delivery:12')
        ->and(new StatusUpdate('w', 'sent', DeliveryStatus::Sent, null, callbackData: 'delivery:x')->deliveryId())->toBeNull();
})->group('TG-APP-18');

test('bir istekte en çok MAX_STATUSES durum işlenir', function (): void {
    $statuses = array_map(static fn (int $i): array => ['id' => 'wamid.'.$i, 'status' => 'sent'], range(1, WebhookPayload::MAX_STATUSES + 5));

    expect(WebhookPayload::statuses(statusPayload($statuses)))->toHaveCount(WebhookPayload::MAX_STATUSES);
})->group('TG-APP-18');
