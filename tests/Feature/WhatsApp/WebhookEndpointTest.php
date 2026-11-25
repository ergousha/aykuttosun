<?php

declare(strict_types=1);

use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\SendAudience;
use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\WhatsAppSettings;
use App\Http\Middleware\VerifyWhatsAppSignature;
use App\Models\MessageDelivery;
use App\Models\WebhookEvent;
use App\Providers\SecurityServiceProvider;
use App\Support\WhatsApp\DeliverySender;
use App\Support\WhatsApp\MessageDispatcher;
use App\Support\WhatsApp\WebhookProcessor;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Tests\Support\WhatsApp\WhatsAppFixtures;

/*
| WhatsApp webhook'u (TG-APP-18, TG-SEC-16, TG-SEC-07; docs/kararlar.md K-D2-06): imza doğrulanmadan hiçbir şey
| işlenmez; durumlar idempotent ve sıra dışı gelse de geri gitmeden uygulanır; oturum, çerez ve CSRF yoktur;
| yanıt önbelleğe alınmaz.
*/

beforeEach(function (): void {
    WhatsAppFixtures::configure();
    $this->event = WhatsAppFixtures::event();
    WhatsAppFixtures::approved($this->event, 1);
    WhatsAppFixtures::acceptAll();
    app(MessageDispatcher::class)->sendNow($this->event, WhatsAppFixtures::template(), SendAudience::Approved);
    $this->delivery = MessageDelivery::query()->firstOrFail();
    $this->wamid = (string) $this->delivery->wamid;
});

/**
 * @param  array<string, string>  $headers
 */
function postWebhook(string $body, ?string $signature, array $headers = []): TestResponse
{
    $server = ['CONTENT_TYPE' => 'application/json'];

    if ($signature !== null) {
        $server['HTTP_X_HUB_SIGNATURE_256'] = $signature;
    }

    foreach ($headers as $name => $value) {
        $server['HTTP_'.strtoupper(str_replace('-', '_', $name))] = $value;
    }

    return test()->call('POST', '/whatsapp/webhook', [], [], [], $server, $body);
}

test('GET doğrulaması: doğru anahtarla hub.challenge düz metin döner, yanlışla 403', function (): void {
    $this->get('/whatsapp/webhook?hub.mode=subscribe&hub.verify_token='.WhatsAppFixtures::VERIFY_TOKEN.'&hub.challenge=1158201444')
        ->assertOk()
        ->assertSee('1158201444', false)
        ->assertHeader('Content-Type', 'text/plain; charset=UTF-8')
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertCookieMissing((string) config('session.cookie'));

    $this->get('/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=yanlis&hub.challenge=1')->assertForbidden();
    $this->get('/whatsapp/webhook?hub.mode=unsubscribe&hub.verify_token='.WhatsAppFixtures::VERIFY_TOKEN.'&hub.challenge=1')->assertForbidden();
    $this->get('/whatsapp/webhook?hub.mode=subscribe&hub.verify_token='.WhatsAppFixtures::VERIFY_TOKEN.'&hub.challenge=%3Cscript%3E')->assertForbidden();
    $this->get('/whatsapp/webhook')->assertForbidden();

    settings()->set(WhatsAppSettings::WEBHOOK_VERIFY_TOKEN, '', encrypted: true);
    config(['services.whatsapp.webhook_verify_token' => null]);
    $this->get('/whatsapp/webhook?hub.mode=subscribe&hub.verify_token=&hub.challenge=1')->assertForbidden();
})->group('TG-APP-18', 'TG-SEC-16');

test('imzası doğru bildirim işlenir: gönderildi → iletildi → okundu, zamanlarıyla', function (): void {
    $body = WhatsAppFixtures::webhookBody([
        WhatsAppFixtures::status($this->wamid, 'sent', 1_795_000_000),
        WhatsAppFixtures::status($this->wamid, 'delivered', 1_795_000_005),
    ]);

    postWebhook($body, WhatsAppFixtures::sign($body))->assertOk()->assertJson(['status' => 'ok'])->assertHeader('Cache-Control', 'no-store, private');

    expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Delivered)
        ->and($this->delivery->delivered_at?->getTimestamp())->toBe(1_795_000_005);

    $read = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status($this->wamid, 'read', 1_795_000_060)]);
    postWebhook($read, WhatsAppFixtures::sign($read))->assertOk();

    expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Read)
        ->and($this->delivery->read_at?->getTimestamp())->toBe(1_795_000_060)
        // "sent" yanıtla zaten işlenmişti: değişiklik yok (stale), iletildi ve okundu uygulandı.
        ->and(WebhookEvent::query()->pluck('outcome', 'status')->all())->toBe(['sent' => WebhookEvent::STALE, 'delivered' => WebhookEvent::APPLIED, 'read' => WebhookEvent::APPLIED]);
})->group('TG-APP-18');

test('imza eksik, yanlış, başka sırla veya gövde değiştirilmişse 403 ve HİÇBİR şey işlenmez', function (string $case): void {
    $body = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status($this->wamid, 'failed', errorCode: 131026)]);
    $signature = match ($case) {
        'eksik' => null,
        'bozuk' => 'sha256=00',
        'başka sır' => WhatsAppFixtures::sign($body, 'baska-sir'),
        'gövde değişmiş' => WhatsAppFixtures::sign(str_replace('failed', 'read', $body)),
        'sha1' => 'sha1='.hash_hmac('sha1', $body, WhatsAppFixtures::APP_SECRET),
    };

    postWebhook($body, $signature)->assertForbidden()->assertJson(['message' => 'İmza doğrulanamadı.']);

    expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Sent)
        ->and(WebhookEvent::query()->count())->toBe(0);
})->with(['eksik', 'bozuk', 'başka sır', 'gövde değişmiş', 'sha1'])->group('TG-SEC-16');

test('uygulama sırrı tanımlı değilse her istek reddedilir; aşırı büyük gövde imzasız reddedilir', function (): void {
    $body = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status($this->wamid, 'read')]);
    $signature = WhatsAppFixtures::sign($body);
    settings()->set(WhatsAppSettings::APP_SECRET, '', encrypted: true);
    config(['services.whatsapp.app_secret' => null]);

    postWebhook($body, $signature)->assertForbidden();
    postWebhook(str_repeat(' ', 2_000_000), null)->assertStatus(413);
    expect(WebhookEvent::query()->count())->toBe(0);
})->group('TG-SEC-16');

test('webhook işleyicisi imza ara katmanının arkasındadır; CSRF istisna listesi kullanılmaz (TG-SEC-07)', function (): void {
    $route = Route::getRoutes()->getByName('whatsapp.webhook');

    expect($route?->gatherMiddleware())->toContain('site')
        ->toContain(VerifyWhatsAppSignature::class)
        ->toContain('throttle:whatsapp-webhook')
        ->not->toContain('web')
        ->and(SecurityServiceProvider::RATE_LIMITS)->toHaveKey('whatsapp-webhook');
})->group('TG-SEC-07', 'TG-SEC-16');

test('aynı bildirim ikinci kez gelince hiçbir şey değişmez (idempotent)', function (): void {
    $body = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status($this->wamid, 'delivered', 1_795_000_005)]);

    postWebhook($body, WhatsAppFixtures::sign($body))->assertOk();
    $updatedAt = $this->delivery->refresh()->updated_at;
    postWebhook($body, WhatsAppFixtures::sign($body))->assertOk();

    expect(WebhookEvent::query()->count())->toBe(1)
        ->and($this->delivery->refresh()->updated_at?->equalTo($updatedAt))->toBeTrue()
        ->and(app(WebhookProcessor::class)->process(json_decode($body, true))->count('duplicate'))->toBe(1);
})->group('TG-APP-18');

test('sıra dışı gelen bildirim durumu geri götürmez; eksik zaman damgası doldurulur', function (): void {
    $read = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status($this->wamid, 'read', 1_795_000_060)]);
    postWebhook($read, WhatsAppFixtures::sign($read))->assertOk();

    $late = WhatsAppFixtures::webhookBody([
        WhatsAppFixtures::status($this->wamid, 'delivered', 1_795_000_005),
        WhatsAppFixtures::status($this->wamid, 'sent', 1_795_000_001),
        WhatsAppFixtures::status($this->wamid, 'failed', 1_795_000_070, errorCode: 131026),
    ]);
    postWebhook($late, WhatsAppFixtures::sign($late))->assertOk();

    expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Read)
        ->and($this->delivery->delivered_at?->getTimestamp())->toBe(1_795_000_060)
        ->and($this->delivery->failed_at)->toBeNull()
        ->and(WebhookEvent::query()->where('outcome', WebhookEvent::STALE)->count())->toBeGreaterThanOrEqual(2);
})->group('TG-APP-18');

test('"failed" bildirimi hata kodu ve maskeli nedenle İletilemedi yapar; sonradan gelen iletim kanıtı kazanır', function (): void {
    $failed = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status($this->wamid, 'failed', 1_795_000_010, errorCode: 131026)]);
    postWebhook($failed, WhatsAppFixtures::sign($failed))->assertOk();

    expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Failed)
        ->and($this->delivery->error_code)->toBe(131026)
        ->and($this->delivery->error_title)->toBe('Numara WhatsApp kullanmıyor veya mesaj iletilemiyor.')
        ->and($this->delivery->error_detail)->toBe('Alıcı +90********01 WhatsApp kullanmıyor');

    $delivered = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status($this->wamid, 'delivered', 1_795_000_020)]);
    postWebhook($delivered, WhatsAppFixtures::sign($delivered))->assertOk();

    expect($this->delivery->refresh()->status)->toBe(DeliveryStatus::Delivered)->and($this->delivery->error_title)->toBeNull();
})->group('TG-APP-18', 'TG-SEC-13');

test('gönderim yanıtından önce gelen bildirim: geri çağrı verisiyle eşleşir; eşleşmeyen saklanır ve wamid gelince uygulanır', function (): void {
    $other = WhatsAppFixtures::approved($this->event, 2);
    Queue::fake();
    app(MessageDispatcher::class)->sendNow($this->event, WhatsAppFixtures::template(TemplateType::Reminder), SendAudience::Approved);
    $reminder = MessageDelivery::query()->where('event_registration_id', $other->id)->where('template_type', 'reminder')->firstOrFail();

    // biz_opaque_callback_data ile eşleşir (wamid henüz kayıtlı değil)
    $early = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status('wamid.erken', 'delivered', 1_795_000_100, deliveryId: $reminder->id)]);
    postWebhook($early, WhatsAppFixtures::sign($early))->assertOk();

    expect($reminder->refresh()->status)->toBe(DeliveryStatus::Delivered)->and($reminder->wamid)->toBe('wamid.erken');

    // Hiçbir şeyle eşleşmeyen bildirim saklanır, wamid kaydedilince uygulanır.
    $orphan = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status('wamid.sonra', 'read', 1_795_000_200)]);
    postWebhook($orphan, WhatsAppFixtures::sign($orphan))->assertOk();
    expect(WebhookEvent::query()->where('wamid', 'wamid.sonra')->value('outcome'))->toBe(WebhookEvent::UNMATCHED);

    $first = MessageDelivery::query()->where('event_registration_id', $other->id)->where('template_type', 'reminder')->firstOrFail();
    $first->forceFill(['wamid' => 'wamid.sonra'])->save();
    app(WebhookProcessor::class)->reconcile('wamid.sonra');

    expect($first->refresh()->status)->toBe(DeliveryStatus::Read)
        ->and(WebhookEvent::query()->where('wamid', 'wamid.sonra')->value('outcome'))->toBe(WebhookEvent::APPLIED);
})->group('TG-APP-18');

test('gönderim yanıtı webhook\'tan sonra gelirse durum geri gitmez (iletildi kalır)', function (): void {
    $other = WhatsAppFixtures::approved($this->event, 3);
    Queue::fake();
    app(MessageDispatcher::class)->sendNow($this->event, WhatsAppFixtures::template(TemplateType::Reminder), SendAudience::Approved);
    $reminder = MessageDelivery::query()->where('event_registration_id', $other->id)->where('template_type', 'reminder')->firstOrFail();
    $early = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status('wamid.905550000003.99', 'delivered', 1_795_000_100, deliveryId: $reminder->id)]);
    postWebhook($early, WhatsAppFixtures::sign($early))->assertOk();
    Http::fake([WhatsAppFixtures::MESSAGES_URL => Http::response(['messages' => [['id' => 'wamid.905550000003.99']]])]);

    // Durum webhook ile ilerlediği için iş artık "Sırada" değildir; gönderim yinelenmez.
    expect(app(DeliverySender::class)->send($reminder->id))->toBeNull()
        ->and($reminder->refresh()->status)->toBe(DeliveryStatus::Delivered);
})->group('TG-APP-18', 'TG-DB-08');

test('bilinmeyen durum ve bozuk JSON: imza doğruysa sırasıyla 200 ve 400; gelen kullanıcı mesajı saklanmaz', function (): void {
    $unknown = WhatsAppFixtures::webhookBody([WhatsAppFixtures::status($this->wamid, 'deleted')]);
    postWebhook($unknown, WhatsAppFixtures::sign($unknown))->assertOk();
    expect(WebhookEvent::query()->value('outcome'))->toBe(WebhookEvent::IGNORED);

    postWebhook('{bozuk', WhatsAppFixtures::sign('{bozuk'))->assertStatus(400);

    $message = (string) json_encode(['object' => 'whatsapp_business_account', 'entry' => [['changes' => [['value' => ['messages' => [['from' => '905550000001', 'id' => 'wamid.gelen', 'text' => ['body' => 'Teşekkürler']]]]]]]]]);
    postWebhook($message, WhatsAppFixtures::sign($message))->assertOk();
    expect(WebhookEvent::query()->count())->toBe(1);
})->group('TG-APP-18', 'TG-SEC-13');

test('webhook IP başına hız sınırlıdır', function (): void {
    RateLimiter::clear('whatsapp-webhook');
    $body = WhatsAppFixtures::webhookBody([]);
    $limit = SecurityServiceProvider::RATE_LIMITS['whatsapp-webhook'];

    for ($i = 0; $i < $limit; $i++) {
        RateLimiter::hit(md5('whatsapp-webhook'.'127.0.0.1'), 60);
    }

    postWebhook($body, WhatsAppFixtures::sign($body))->assertStatus(429);
})->group('TG-SEC-10');
