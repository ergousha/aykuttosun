<?php

declare(strict_types=1);

use App\Domain\Settings\Settings;
use App\Domain\Zoom\ZoomMode;
use App\Domain\Zoom\ZoomSettings;
use App\Filament\Resources\Events\Pages\CreateEvent;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Models\Event;
use App\Models\User;
use App\Support\Events\EventCopier;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\Events\EventFixtures;

/*
| Filament EventForm Zoom API toplantı oluşturma, güvenlik bayrakları ve senkronizasyon (#66, TG-TST-06).
*/

function enableFakeZoomConfig(): void
{
    $settings = app(Settings::class);
    $settings->set(ZoomSettings::ENABLED, true);
    $settings->set(ZoomSettings::ACCOUNT_ID, 'acc-test', encrypted: true);
    $settings->set(ZoomSettings::CLIENT_ID, 'cli-test', encrypted: true);
    $settings->set(ZoomSettings::CLIENT_SECRET, 'sec-test', encrypted: true);
    $settings->set(ZoomSettings::HOST_USER_ID, 'me');
    $settings->set(ZoomSettings::SDK_CLIENT_ID, 'sdk-id-test', encrypted: true);
    $settings->set(ZoomSettings::SDK_CLIENT_SECRET, 'sdk-sec-test', encrypted: true);
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-11-25 10:00:00', 'UTC'));
    EventFixtures::consent();
    $this->editor = User::factory()->editor()->create();
    $this->actingAs($this->editor);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('api_embedded Zoom etkinliği oluşturulunca Zoom API güvenlik bayrakları ve takip PATCH ile toplantı açılır', function (): void {
    enableFakeZoomConfig();

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-prov-1', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/users/me/meetings' => Http::response([
            'id' => 84512345678,
            'join_url' => 'https://us02web.zoom.us/j/84512345678?pwd=ZoomApiPass',
            'password' => 'ZoomApiPass',
        ], 201),
        'https://api.zoom.us/v2/meetings/84512345678' => Http::response([], 204),
    ]);

    Livewire::test(CreateEvent::class)
        ->fillForm([
            'title' => 'Tevhidhâne Gömülü Dersi',
            'medium' => 'zoom',
            'zoom_mode' => ZoomMode::ApiEmbedded->value,
            'starts_at' => '2026-12-09 21:00',
            'ends_at' => '2026-12-09 22:30',
            'approval_mode' => 'manual',
            'status' => 'published',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Zoom toplantısı oluşturuldu');

    $event = Event::query()->sole();

    expect($event->zoom_mode)->toBe(ZoomMode::ApiEmbedded)
        ->and($event->zoom_external_id)->toBe('84512345678')
        ->and($event->zoom_meeting_id)->toBe('84512345678')
        ->and($event->zoom_passcode)->toBe('ZoomApiPass')
        ->and($event->zoom_settings_synced_at)->not->toBeNull();

    Http::assertSent(static function (Request $request): bool {
        if ($request->method() !== 'POST' || $request->url() !== 'https://api.zoom.us/v2/users/me/meetings') {
            return false;
        }

        $body = $request->data();
        $settings = $body['settings'] ?? [];

        return $body['topic'] === 'Tevhidhâne Gömülü Dersi'
            && $body['type'] === 2
            && $body['timezone'] === 'Europe/Istanbul'
            && $body['duration'] === 90
            && ($settings['approval_type'] ?? null) === 1
            && ($settings['allow_multiple_devices'] ?? null) === true
            && ($settings['use_pmi'] ?? null) === false
            && ($settings['join_before_host'] ?? null) === true
            && ($settings['jbh_time'] ?? null) === 0
            && ($settings['waiting_room'] ?? null) === false
            && ($settings['mute_upon_entry'] ?? null) === true
            && ($settings['registrants_confirmation_email'] ?? null) === false
            && ($settings['registrants_email_notification'] ?? null) === false;
    });

    Http::assertSent(static function (Request $request): bool {
        if ($request->method() !== 'PATCH' || $request->url() !== 'https://api.zoom.us/v2/meetings/84512345678') {
            return false;
        }

        $settings = $request->data()['settings'] ?? [];

        return ($settings['registrants_confirmation_email'] ?? null) === false
            && ($settings['approval_type'] ?? null) === 1
            && ($settings['allow_multiple_devices'] ?? null) === true
            && ($settings['join_before_host'] ?? null) === true
            && ($settings['jbh_time'] ?? null) === 0
            && ($settings['waiting_room'] ?? null) === false
            && ($settings['mute_upon_entry'] ?? null) === true;
    });
})->group('TG-TST-06', 'TG-SEC-16');

test('api_embedded etkinlikte tarih değişikliği PATCH, iptal ise DELETE ile Zoom\'a yansır', function (): void {
    enableFakeZoomConfig();

    $event = Event::factory()->published()->apiEmbedded('84599990000')->create([
        'title' => 'Haftalık Ders',
        'starts_at' => Carbon::parse('2026-12-09 18:00:00', 'UTC'),
        'ends_at' => Carbon::parse('2026-12-09 19:30:00', 'UTC'),
    ]);

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-sync-1', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84599990000' => Http::response([], 204),
    ]);

    Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
        ->fillForm(['starts_at' => '2026-12-10 21:00', 'ends_at' => '2026-12-10 22:30'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Zoom toplantı saati eşitlendi');

    Http::assertSent(static fn (Request $req): bool => $req->method() === 'PATCH'
        && $req->url() === 'https://api.zoom.us/v2/meetings/84599990000'
        && ($req->data()['timezone'] ?? null) === 'Europe/Istanbul');

    Livewire::test(EditEvent::class, ['record' => $event->getRouteKey()])
        ->fillForm(['cancelled_at' => true, 'cancellation_note' => 'Ertelendi.'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Zoom toplantısı iptal edildi');

    Http::assertSent(static fn (Request $req): bool => $req->method() === 'DELETE'
        && $req->url() === 'https://api.zoom.us/v2/meetings/84599990000');

    // İptal sonrası dış toplantı alanları temizlenir; iptal geri alınınca yeni toplantı açılabilir.
    $event->refresh();
    expect($event->zoom_external_id)->toBeNull()
        ->and($event->zoom_url)->toBeNull()
        ->and($event->zoom_settings_synced_at)->toBeNull();
})->group('TG-TST-06');

test('takip PATCH hatasında oluşturulan toplantı yetim kalmaz ve kimlik korunur', function (): void {
    enableFakeZoomConfig();

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-patch-fail', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/users/me/meetings' => Http::response([
            'id' => 84511112222,
            'join_url' => 'https://us02web.zoom.us/j/84511112222?pwd=Safe',
            'password' => 'Safe',
        ], 201),
        'https://api.zoom.us/v2/meetings/84511112222' => Http::response(['message' => 'rate limited'], 429),
    ]);

    Livewire::test(CreateEvent::class)
        ->fillForm([
            'title' => 'PATCH Hata Dersi',
            'medium' => 'zoom',
            'zoom_mode' => ZoomMode::ApiEmbedded->value,
            'starts_at' => '2026-12-09 21:00',
            'ends_at' => '2026-12-09 22:00',
            'approval_mode' => 'manual',
            'status' => 'published',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Zoom toplantısı oluşturuldu');

    $event = Event::query()->sole();
    expect($event->zoom_external_id)->toBe('84511112222')
        ->and($event->zoom_url)->toBe('https://us02web.zoom.us/j/84511112222?pwd=Safe')
        ->and($event->zoom_settings_synced_at)->toBeNull();
})->group('TG-TST-06');

test('api_embedded kipinden manual_shared veya başka mecraya geçilince eski Zoom toplantısı silinir ve kırık API bağlantısı temizlenir', function (): void {
    enableFakeZoomConfig();

    $event1 = Event::factory()->published()->apiEmbedded('84533334444')->create([
        'zoom_url' => 'https://us02web.zoom.us/j/84533334444?pwd=ApiOnly',
    ]);
    $event2 = Event::factory()->published()->apiEmbedded('84555556666')->create();

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-switch', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/*' => Http::response([], 204),
    ]);

    // api_embedded -> manual_shared (yeni manuel URL girilmeden): eski toplantı silinir ve API URL'si temizlenir.
    Livewire::test(EditEvent::class, ['record' => $event1->getRouteKey()])
        ->fillForm(['zoom_mode' => ZoomMode::ManualShared->value])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Elle paylaşılan bağlantıya geçildi');

    $event1->refresh();
    expect($event1->zoom_mode)->toBe(ZoomMode::ManualShared)
        ->and($event1->zoom_external_id)->toBeNull()
        ->and($event1->zoom_url)->toBeNull();

    // Zoom -> InPerson: eski Zoom toplantısı yetim kalmadan DELETE ile kaldırılır.
    Livewire::test(EditEvent::class, ['record' => $event2->getRouteKey()])
        ->fillForm(['medium' => 'in_person', 'location' => 'Konya'])
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Önceki Zoom API toplantısı kaldırıldı');

    Http::assertSent(static fn (Request $req): bool => $req->method() === 'DELETE'
        && $req->url() === 'https://api.zoom.us/v2/meetings/84533334444');
    Http::assertSent(static fn (Request $req): bool => $req->method() === 'DELETE'
        && $req->url() === 'https://api.zoom.us/v2/meetings/84555556666');
})->group('TG-TST-06');

test('Zoom kapalıyken api_embedded etkinlik oluşturulursa sessizce geçilmez ve uyarı bildirimi gösterilir', function (): void {
    Http::fake();

    Livewire::test(CreateEvent::class)
        ->fillForm([
            'title' => 'Zoom Kapalı Dersi',
            'medium' => 'zoom',
            'zoom_mode' => ZoomMode::ApiEmbedded->value,
            'starts_at' => '2026-12-09 21:00',
            'ends_at' => '2026-12-09 22:00',
            'approval_mode' => 'manual',
            'status' => 'published',
        ])
        ->call('create')
        ->assertHasNoFormErrors()
        ->assertNotified('Etkinlik kaydedildi ancak Zoom toplantısı oluşturulmadı');

    Http::assertNothingSent();
})->group('TG-TST-06');

test('manual_shared acil durum yedeğinde Zoom API çağrısı yapılmaz ve kopyalama api_embedded kimliğini temizler', function (): void {
    enableFakeZoomConfig();
    Http::fake();

    Livewire::test(CreateEvent::class)
        ->fillForm([
            'title' => 'Yedek Ders',
            'medium' => 'zoom',
            'zoom_mode' => ZoomMode::ManualShared->value,
            'starts_at' => '2026-12-09 21:00',
            'ends_at' => '2026-12-09 22:00',
            'zoom_url' => 'https://us02web.zoom.us/j/81122334455',
            'status' => 'published',
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    Http::assertNothingSent();

    $apiEvent = Event::factory()->published()->apiEmbedded('84500001111')->create();
    $copy = app(EventCopier::class)->copy($apiEvent, Carbon::parse('2026-12-16 19:00', 'UTC'));

    expect($copy->zoom_mode)->toBe(ZoomMode::ApiEmbedded)
        ->and($copy->zoom_external_id)->toBeNull()
        ->and($copy->zoom_settings_synced_at)->toBeNull()
        ->and($copy->zoom_url)->toBeNull();
})->group('TG-DB-02', 'TG-TST-06');

test('zoom:sync-meetings komutu yalnızca yaklaşan gömülü Zoom toplantılarını güncel ayarlarla eşitler', function (): void {
    // Zoom kapalıyken hata kodu döner.
    config(['services.zoom.enabled' => false]);
    $this->artisan('zoom:sync-meetings')->assertFailed();

    enableFakeZoomConfig();

    // Eşitlenecek yaklaşan toplantı yoksa başarılı bilgi verir.
    $this->artisan('zoom:sync-meetings')->assertSuccessful();

    $upcoming = Event::factory()->published()->apiEmbedded('84588880001')
        ->startingAt(Carbon::parse('2026-12-09 18:00:00', 'UTC'), 90)
        ->create(['title' => 'Yaklaşan Ders', 'zoom_settings_synced_at' => null]);

    // Bitmiş, iptal edilmiş ve manual_shared etkinlikler atlanmalıdır.
    Event::factory()->published()->apiEmbedded('84588880002')->past()->create();
    Event::factory()->published()->apiEmbedded('84588880003')->cancelled()
        ->startingAt(Carbon::parse('2026-12-10 18:00:00', 'UTC'), 90)
        ->create();
    Event::factory()->published()
        ->startingAt(Carbon::parse('2026-12-11 18:00:00', 'UTC'), 90)
        ->create(['zoom_mode' => ZoomMode::ManualShared]);

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-batch-1', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84588880001' => Http::response([], 204),
    ]);

    $this->artisan('zoom:sync-meetings')->assertSuccessful();

    expect($upcoming->refresh()->zoom_settings_synced_at)->not->toBeNull();

    Http::assertSent(static function (Request $request): bool {
        if ($request->method() !== 'PATCH' || $request->url() !== 'https://api.zoom.us/v2/meetings/84588880001') {
            return false;
        }

        $settings = $request->data()['settings'] ?? [];

        return ($settings['join_before_host'] ?? null) === true
            && ($settings['jbh_time'] ?? null) === 0
            && ($settings['waiting_room'] ?? null) === false
            && ($settings['mute_upon_entry'] ?? null) === true
            && ($settings['allow_multiple_devices'] ?? null) === true;
    });
    Http::assertNotSent(static fn (Request $request): bool => str_contains($request->url(), '84588880002')
        || str_contains($request->url(), '84588880003'));

    // Kısmi API hatasında komut uyarı vererek FAILURE döner.
    Event::factory()->published()->apiEmbedded('84588880004')
        ->startingAt(Carbon::parse('2026-12-12 18:00:00', 'UTC'), 90)
        ->create(['title' => 'Hatalı Ders']);

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-batch-2', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84588880001' => Http::response([], 204),
        'https://api.zoom.us/v2/meetings/84588880004' => Http::response(['message' => 'Server error'], 500),
    ]);

    $this->artisan('zoom:sync-meetings')->assertFailed();
})->group('TG-TST-06');
