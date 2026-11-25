<?php

declare(strict_types=1);

use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\SendAudience;
use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\WhatsAppSettings;
use App\Models\MessageDelivery;
use App\Models\Setting;
use App\Support\Events\ParticipantAnonymizer;
use App\Support\Logging\MaskPhoneNumbers;
use App\Support\WhatsApp\EventMessaging;
use App\Support\WhatsApp\MessageDispatcher;
use App\Support\WhatsApp\WhatsAppConfig;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\Support\WhatsApp\WhatsAppFixtures;

/*
| Kişisel veri ve gizlilik (TG-SEC-13/15, TG-CFG-09/10, TG-SEC-16; K-D2-02/03/08).
*/

beforeEach(function (): void {
    WhatsAppFixtures::configure();
    $this->event = WhatsAppFixtures::event();
});

test('anonimleştirilen katılımcının gönderim kayıtlarından maskeli numara ve hata ayrıntısı silinir; durumlar kalır', function (): void {
    $registration = WhatsAppFixtures::approved($this->event, 9);
    $kept = WhatsAppFixtures::approved($this->event, 2);
    Http::fake([WhatsAppFixtures::MESSAGES_URL => Http::response(['error' => ['code' => 131026, 'message' => 'x', 'error_data' => ['details' => '+905550000009 yok']]], 400)]);
    app(MessageDispatcher::class)->sendNow($this->event, WhatsAppFixtures::template(), SendAudience::Approved);

    app(ParticipantAnonymizer::class)->anonymize($registration->participant()->firstOrFail());

    $scrubbed = MessageDelivery::query()->where('event_registration_id', $registration->id)->firstOrFail();
    $other = MessageDelivery::query()->where('event_registration_id', $kept->id)->firstOrFail();

    expect($scrubbed->recipient_masked)->toBeNull()
        ->and($scrubbed->error_detail)->toBeNull()
        ->and($scrubbed->status)->toBe(DeliveryStatus::Failed)
        ->and($scrubbed->error_code)->toBe(131026)
        ->and($other->recipient_masked)->toBe('+90********02')
        ->and(app(EventMessaging::class)->summary($this->event, TemplateType::ZoomLink)->failed())->toBe(2);
})->group('TG-SEC-15');

test('gizli ayarlar veritabanında şifreli; panel ayarı ortam değişkeninden önceliklidir', function (): void {
    $row = Setting::query()->where('key', WhatsAppSettings::ACCESS_TOKEN)->firstOrFail();
    $config = app(WhatsAppConfig::class);

    expect($row->is_encrypted)->toBeTrue()
        ->and((string) $row->getRawOriginal('value'))->not->toContain(WhatsAppFixtures::ACCESS_TOKEN)
        ->and($config->accessToken())->toBe(WhatsAppFixtures::ACCESS_TOKEN)
        ->and($config->source(WhatsAppSettings::ACCESS_TOKEN, 'access_token'))->toBe('panel');

    settings()->set(WhatsAppSettings::ACCESS_TOKEN, '', encrypted: true);
    settings()->set(WhatsAppSettings::GRAPH_BASE_URL, '');
    config(['services.whatsapp.access_token' => 'sahte-ortam-anahtari', 'services.whatsapp.graph_base_url' => null]);

    expect($config->accessToken())->toBe('sahte-ortam-anahtari')
        ->and($config->source(WhatsAppSettings::ACCESS_TOKEN, 'access_token'))->toBe('env')
        ->and($config->graphBaseUrl())->toBe(WhatsAppSettings::MOCK_GRAPH_BASE_URL)
        ->and(WhatsAppConfig::masked('sahte-ortam-anahtari'))->toBe('••••••••tari')
        ->and(WhatsAppConfig::masked('kisa'))->toBe('••••••••')
        ->and(WhatsAppConfig::masked(''))->toBeNull();

    settings()->set(WhatsAppSettings::API_VERSION, 'bozuk');
    settings()->set(WhatsAppSettings::TEMPLATE_LANGUAGE, '');
    expect($config->apiVersion())->toBe('v23.0')->and($config->templateLanguage())->toBe('tr');
})->group('TG-CFG-09');

test('test ortamının izin listesinde taklit var, Meta yok (hazırlık ve testler Meta\'ya bağlanamaz)', function (): void {
    $allowlist = config('services.outbound_allowlist');

    expect($allowlist)->toContain(WhatsAppSettings::MOCK_GRAPH_BASE_URL)
        ->not->toContain(WhatsAppSettings::META_GRAPH_HOST);
})->group('TG-CFG-10', 'TG-SEC-16');

test('gönderim hatası günlüğe numarasız yazılır', function (): void {
    $path = storage_path('logs/whatsapp-maske-'.bin2hex(random_bytes(4)).'.log');
    config(['logging.channels.whatsapp_test' => ['driver' => 'single', 'path' => $path, 'tap' => [MaskPhoneNumbers::class]], 'logging.default' => 'whatsapp_test']);
    Log::forgetChannel('whatsapp_test');

    try {
        WhatsAppFixtures::approved($this->event, 1);
        Http::fake([WhatsAppFixtures::MESSAGES_URL => Http::response(WhatsAppFixtures::graphError(190, 'Invalid token for +905550000001'), 401)]);
        app(MessageDispatcher::class)->sendNow($this->event, WhatsAppFixtures::template(), SendAudience::Approved);
        Log::warning('WhatsApp ayrıntı: +905550000001');

        $log = (string) file_get_contents($path);

        expect($log)->toContain('ayar hatasıyla reddedildi')
            ->toContain('"code":190')
            ->not->toContain('5550000001');
    } finally {
        @unlink($path);
    }
})->group('TG-SEC-13');
