<?php

declare(strict_types=1);

namespace Tests\Support\WhatsApp;

use App\Domain\Settings\Settings;
use App\Domain\WhatsApp\TemplateType;
use App\Domain\WhatsApp\WebhookSignature;
use App\Domain\WhatsApp\WhatsAppSettings;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MessageTemplate;
use Database\Factories\EventRegistrationFactory;
use GuzzleHttp\Promise\PromiseInterface;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;

/**
 * WhatsApp testlerinin ortak kurulumu. Gerçek Meta'ya istek yoktur (TG-TST-06): grafik adresi taklittir ve testler
 * Http::fake ile yanıtlar; TestCase Http::preventStrayRequests() çağırır. Numaralar yalnızca +90 555 000 00 0X.
 */
final class WhatsAppFixtures
{
    public const string PHONE_NUMBER_ID = '100000000000001';

    public const string ACCESS_TOKEN = 'sahte-erisim-anahtari';

    public const string APP_SECRET = 'sahte-uygulama-sirri';

    public const string VERIFY_TOKEN = 'sahte-dogrulama-anahtari';

    public const string MESSAGES_URL = WhatsAppSettings::MOCK_GRAPH_BASE_URL.'/v23.0/'.self::PHONE_NUMBER_ID.'/messages';

    public static function configure(bool $enabled = true): void
    {
        $settings = app(Settings::class);
        $settings->set(WhatsAppSettings::ENABLED, $enabled);
        $settings->set(WhatsAppSettings::PHONE_NUMBER_ID, self::PHONE_NUMBER_ID);
        $settings->set(WhatsAppSettings::ACCESS_TOKEN, self::ACCESS_TOKEN, encrypted: true);
        $settings->set(WhatsAppSettings::APP_SECRET, self::APP_SECRET, encrypted: true);
        $settings->set(WhatsAppSettings::WEBHOOK_VERIFY_TOKEN, self::VERIFY_TOKEN, encrypted: true);
        $settings->set(WhatsAppSettings::API_VERSION, 'v23.0');
        $settings->set(WhatsAppSettings::GRAPH_BASE_URL, WhatsAppSettings::MOCK_GRAPH_BASE_URL);
        $settings->set(WhatsAppSettings::RATE_PER_MINUTE, 60);
        $settings->set(WhatsAppSettings::MAX_ATTEMPTS, 5);
        $settings->set(WhatsAppSettings::BACKOFF_SECONDS, [60, 300, 900, 3600]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function event(array $attributes = []): Event
    {
        return Event::factory()->published()->create($attributes);
    }

    public static function approved(Event $event, int $phone, bool $consent = true, ?string $name = null): EventRegistration
    {
        $factory = EventRegistration::factory()->for($event)->phone($phone);

        if ($consent) {
            $factory = $factory->consented();
        }

        if ($name !== null) {
            $factory = $factory->state(['full_name' => $name]);
        }

        return $factory->approved()->create()->refresh();
    }

    public static function template(TemplateType $type = TemplateType::ZoomLink): MessageTemplate
    {
        return $type === TemplateType::ZoomLink
            ? MessageTemplate::factory()->create()
            : MessageTemplate::factory()->type($type)->create();
    }

    /**
     * Meta taklidi: her gönderim kabul edilir; wamid alıcı numarası ve sıra numarasından üretilir.
     */
    public static function acceptAll(): void
    {
        $counter = 0;

        Http::fake([
            WhatsAppSettings::MOCK_GRAPH_BASE_URL.'/*' => static function (Request $request) use (&$counter): PromiseInterface {
                $counter++;
                $to = (string) ($request->data()['to'] ?? '');

                return Http::response([
                    'messaging_product' => 'whatsapp',
                    'contacts' => [['input' => $to, 'wa_id' => $to]],
                    'messages' => [['id' => 'wamid.'.$to.'.'.$counter]],
                ]);
            },
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    public static function graphError(int $code, string $message = 'Hata'): array
    {
        return ['error' => ['message' => $message, 'type' => 'OAuthException', 'code' => $code, 'fbtrace_id' => 'test']];
    }

    /**
     * @param  list<array<string, mixed>>  $statuses
     */
    public static function webhookBody(array $statuses): string
    {
        return json_encode([
            'object' => 'whatsapp_business_account',
            'entry' => [[
                'id' => '100000000000002',
                'changes' => [[
                    'field' => 'messages',
                    'value' => [
                        'messaging_product' => 'whatsapp',
                        'metadata' => ['display_phone_number' => '905550000000', 'phone_number_id' => self::PHONE_NUMBER_ID],
                        'statuses' => $statuses,
                    ],
                ]],
            ]],
        ], JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, mixed>
     */
    public static function status(string $wamid, string $status, int $timestamp = 1_795_000_000, ?int $errorCode = null, ?int $deliveryId = null): array
    {
        $item = ['id' => $wamid, 'status' => $status, 'timestamp' => (string) $timestamp, 'recipient_id' => '905550000001'];

        if ($errorCode !== null) {
            $item['errors'] = [['code' => $errorCode, 'title' => 'Message undeliverable', 'message' => 'Message undeliverable', 'error_data' => ['details' => 'Alıcı +905550000001 WhatsApp kullanmıyor']]];
        }

        if ($deliveryId !== null) {
            $item['biz_opaque_callback_data'] = 'delivery:'.$deliveryId;
        }

        return $item;
    }

    public static function sign(string $body, string $secret = self::APP_SECRET): string
    {
        return WebhookSignature::sign($body, $secret);
    }

    public static function digits(int $phone): string
    {
        return ltrim(EventRegistrationFactory::testPhone($phone), '+');
    }
}
