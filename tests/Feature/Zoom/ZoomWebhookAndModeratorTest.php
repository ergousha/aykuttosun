<?php

declare(strict_types=1);

use App\Domain\Events\EmailDeliveryStatus;
use App\Domain\Events\EmailDeliveryType;
use App\Domain\Settings\Settings;
use App\Domain\Zoom\JoinPassStatus;
use App\Domain\Zoom\ZoomSettings;
use App\Domain\Zoom\ZoomWebhookVerifier;
use App\Exceptions\ZoomException;
use App\Filament\Resources\AuditLogs\AuditLogPresenter;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\RegistrationsRelationManager;
use App\Jobs\DeleteZoomRegistrant;
use App\Jobs\SyncZoomRegistrantStatus;
use App\Mail\JoinPassResetMail;
use App\Models\AuditLog;
use App\Models\EmailDelivery;
use App\Models\Event;
use App\Models\EventJoinPass;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Models\Participant;
use App\Models\User;
use App\Models\ZoomWebhookEvent;
use App\Providers\SecurityServiceProvider;
use App\Support\Events\ParticipantAnonymizer;
use App\Support\Members\MemberAnonymizer;
use App\Support\Zoom\ZoomOAuthTokenProvider;
use App\Support\Zoom\ZoomWebhookProcessor;
use Database\Factories\EventFactory;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\Support\Events\EventFixtures;

/*
| Zoom Webhook doğrulaması (CRC + HMAC-SHA256), senkron deny kilidi (+ kuyruk yedeği),
| participant_left / meeting.ended, 90 gün temizlik cron'u, Filament canlı katılım rozeti +
| moderatör aksiyonları (Giriş Hakkını Sıfırla / Erişimi İptal Et + JoinPassResetMail + audit_logs)
| ve KVKK ScrubEventJoinPasses temizliği (#67).
*/

const TEST_WEBHOOK_SECRET = 'zoom-webhook-sir-test-2026';

function setupZoomWebhookEnv(): void
{
    $settings = app(Settings::class);
    $settings->set(ZoomSettings::ENABLED, true);
    $settings->set(ZoomSettings::ACCOUNT_ID, 'acc-wh', encrypted: true);
    $settings->set(ZoomSettings::CLIENT_ID, 'cli-wh', encrypted: true);
    $settings->set(ZoomSettings::CLIENT_SECRET, 'sec-wh', encrypted: true);
    $settings->set(ZoomSettings::HOST_USER_ID, 'me');
    $settings->set(ZoomSettings::SDK_CLIENT_ID, 'sdk-wh', encrypted: true);
    $settings->set(ZoomSettings::SDK_CLIENT_SECRET, 'sdk-sec-wh-123456', encrypted: true);
    $settings->set(ZoomSettings::WEBHOOK_SECRET_TOKEN, TEST_WEBHOOK_SECRET, encrypted: true);
    $settings->set(ZoomSettings::JOIN_WINDOW_MINUTES, 15);
}

/**
 * @param  array<string, mixed>  $payload
 */
function postSignedZoomWebhook(mixed $test, array $payload, ?string $secret = TEST_WEBHOOK_SECRET, ?string $timestamp = null): mixed
{
    $rawBody = json_encode($payload, JSON_THROW_ON_ERROR);
    $ts = $timestamp ?? (string) Carbon::now()->getTimestamp();
    $headers = [
        'Content-Type' => 'application/json',
        ZoomWebhookVerifier::TIMESTAMP_HEADER => $ts,
    ];

    if ($secret !== null && $secret !== '') {
        $headers[ZoomWebhookVerifier::SIGNATURE_HEADER] = app(ZoomWebhookVerifier::class)->signature($rawBody, $ts, $secret);
    }

    return $test->call('POST', '/zoom/webhook', [], [], [], transformWebhookHeaders($headers), $rawBody);
}

/**
 * @param  array<string, string>  $headers
 * @return array<string, string>
 */
function transformWebhookHeaders(array $headers): array
{
    $server = [];

    foreach ($headers as $name => $value) {
        $key = strtoupper(str_replace('-', '_', $name));
        $server[$key === 'CONTENT_TYPE' ? 'CONTENT_TYPE' : 'HTTP_'.$key] = $value;
    }

    return $server;
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-04 18:10:00', 'UTC'));
    EventFixtures::consent();
    setupZoomWebhookEnv();
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('POST /zoom/webhook CSRF istisna listesini boş bırakarak CRC url_validation ve imza doğrulamasını geçer', function (): void {
    expect(app(PreventRequestForgery::class)->getExcludedPaths())->toBe([]);

    // 1. Geçerli CRC el sıkışması (endpoint.url_validation)
    $crcResponse = postSignedZoomWebhook($this, [
        'event' => 'endpoint.url_validation',
        'event_ts' => 1796407800000,
        'payload' => ['plainToken' => 'zoom-crc-plain-token-xyz'],
    ]);

    $crcResponse->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson([
            'plainToken' => 'zoom-crc-plain-token-xyz',
            'encryptedToken' => hash_hmac('sha256', 'zoom-crc-plain-token-xyz', TEST_WEBHOOK_SECRET),
        ]);

    // 2. Hatalı imza → 403
    postSignedZoomWebhook($this, ['event' => 'endpoint.url_validation', 'payload' => ['plainToken' => 'x']], secret: 'yanlis-sir')
        ->assertForbidden()
        ->assertHeader('Cache-Control', 'no-store, private');

    // 3. Eksik imza → 403
    postSignedZoomWebhook($this, ['event' => 'endpoint.url_validation', 'payload' => ['plainToken' => 'x']], secret: null)
        ->assertForbidden();

    // 4. Bayat zaman damgası (>300 sn) → 403
    postSignedZoomWebhook(
        $this,
        ['event' => 'meeting.ended', 'payload' => ['object' => ['id' => '84500001111']]],
        timestamp: (string) Carbon::now()->subSeconds(305)->getTimestamp(),
    )->assertForbidden();

    // 5. Gizli anahtar tanımsızsa → 403
    app(Settings::class)->forget(ZoomSettings::WEBHOOK_SECRET_TOKEN);
    config(['services.zoom.webhook_secret_token' => null]);
    postSignedZoomWebhook($this, ['event' => 'meeting.ended'])
        ->assertForbidden();
})->group('TG-SEC-07', 'TG-SEC-16');

test('meeting.participant_joined senkron deny kilidi uygular, sentetik e-posta yedeğiyle eşleşir ve idempotenttir', function (): void {
    $memberA = Member::factory()->create(['full_name' => 'Ayşe Yılmaz']);
    $memberB = Member::factory()->create(['full_name' => 'Mehmet Demir']);
    $event = Event::factory()->published()->apiEmbedded('84511223344')
        ->startingAt(Carbon::parse('2026-12-04 18:15:00', 'UTC'), 90)
        ->create();

    $regA = EventRegistration::factory()->for($event)->forMember($memberA)->approved()->create();
    $passA = EventJoinPass::factory()->forRegistration($regA)->claimed()->create([
        'zoom_registrant_id' => 'reg-zoom-A',
        'zoom_join_url' => 'https://us02web.zoom.us/w/84511223344?tk=tk-A',
    ]);

    $regB = EventRegistration::factory()->for($event)->forMember($memberB)->approved()->create();
    $passB = EventJoinPass::factory()->forRegistration($regB)->claimed()->create([
        'zoom_registrant_id' => 'reg-zoom-B',
        'zoom_join_url' => 'https://us02web.zoom.us/w/84511223344?tk=tk-B',
    ]);

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'wh-tok-1', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84511223344/registrants/status' => Http::response([], 204),
    ]);

    $joinedPayloadA = [
        'event' => 'meeting.participant_joined',
        'event_ts' => 1796407801000,
        'payload' => [
            'object' => [
                'id' => '84511223344',
                'participant' => [
                    'registrant_id' => 'reg-zoom-A',
                    'email' => $passA->synthetic_email,
                    'join_time' => '2026-12-04T18:10:01Z',
                ],
            ],
        ],
    ];

    postSignedZoomWebhook($this, $joinedPayloadA)
        ->assertOk()
        ->assertJsonPath('status', ZoomWebhookProcessor::OUTCOME_PROCESSED);

    $passA->refresh();
    expect($passA->joined_at?->toIso8601String())->toBe('2026-12-04T18:10:01+00:00')
        ->and($passA->is_in_meeting)->toBeTrue()
        ->and($passA->status())->toBe(JoinPassStatus::InMeeting);

    // Senkron deny isteği gönderildi.
    Http::assertSent(static fn (Request $request): bool => $request->method() === 'PUT'
        && $request->url() === 'https://api.zoom.us/v2/meetings/84511223344/registrants/status'
        && ($request->data()['action'] ?? null) === 'deny'
        && ($request->data()['registrants'][0]['id'] ?? null) === 'reg-zoom-A');

    // Aynı olayın tekrarı idempotenttir: yeni Zoom API çağrısı yapılmaz, yeni satır açılmaz.
    postSignedZoomWebhook($this, $joinedPayloadA)
        ->assertOk()
        ->assertJsonPath('status', ZoomWebhookProcessor::OUTCOME_DUPLICATE);

    expect(ZoomWebhookEvent::query()->count())->toBe(1);
    Http::assertSentCount(2); // 1 OAuth + 1 deny.

    // Yedek eşleştirme: registrant_id gelmese bile sentetik e-posta üzerinden passB eşleşir.
    postSignedZoomWebhook($this, [
        'event' => 'meeting.participant_joined',
        'event_ts' => 1796407805000,
        'payload' => [
            'object' => [
                'id' => 84511223344,
                'participant' => [
                    'email' => $passB->synthetic_email,
                    'join_time' => '2026-12-04T18:10:05Z',
                ],
            ],
        ],
    ])->assertOk()->assertJsonPath('status', ZoomWebhookProcessor::OUTCOME_PROCESSED);

    expect($passB->refresh()->is_in_meeting)->toBeTrue()
        ->and($passB->joined_at)->not->toBeNull();

    // zoom_webhook_events satırları kişisel veri saklamaz.
    $eventRow = ZoomWebhookEvent::query()->first();
    expect($eventRow)->not->toBeNull()
        ->and($eventRow->event_join_pass_id)->toBe($passA->id)
        ->and($eventRow->processed_at)->not->toBeNull();
})->group('TG-ARC-02', 'TG-SEC-13', 'TG-TST-06');

test('senkron deny geçici ağ hatasında SyncZoomRegistrantStatus kuyruk yedeğini tetikler ve sıfırlama sonrası bayat deny atlanır', function (): void {
    Queue::fake();

    $member = Member::factory()->create();
    $event = Event::factory()->published()->apiEmbedded('84522334455')
        ->startingAt(Carbon::parse('2026-12-04 18:15:00', 'UTC'), 90)
        ->create();
    $reg = EventRegistration::factory()->for($event)->forMember($member)->approved()->create();
    $pass = EventJoinPass::factory()->forRegistration($reg)->claimed()->create([
        'zoom_registrant_id' => 'reg-transient-1',
        'zoom_join_url' => 'https://us02web.zoom.us/w/84522334455?tk=tk-trans',
    ]);

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-t', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84522334455/registrants/status' => Http::sequence()
            ->whenEmpty(Http::response([], 204))
            ->pushFailedConnection('Timeout after 2s')
            ->push([], 204),
    ]);

    postSignedZoomWebhook($this, [
        'event' => 'meeting.participant_joined',
        'event_ts' => 1796407810000,
        'payload' => [
            'object' => [
                'id' => '84522334455',
                'participant' => [
                    'registrant_id' => 'reg-transient-1',
                    'email' => $pass->synthetic_email,
                    'join_time' => '2026-12-04T18:10:10Z',
                ],
            ],
        ],
    ])->assertOk();

    // Geçiş hakkı yine de kilitli işaretlendi ve kuyruk yedeği planlandı.
    expect($pass->refresh()->is_in_meeting)->toBeTrue()
        ->and($pass->joined_at)->not->toBeNull();

    Queue::assertPushed(SyncZoomRegistrantStatus::class, static fn (SyncZoomRegistrantStatus $job): bool => $job->joinPassId === $pass->id && $job->action === 'deny');

    // Kuyruk işi çalıştığında Zoom API'ye deny gönderir (sıradaki 204 yanıtı).
    app()->call([new SyncZoomRegistrantStatus($pass->id, 'deny'), 'handle']);
    Http::assertSent(static fn (Request $request): bool => $request->method() === 'PUT' && ($request->data()['action'] ?? null) === 'deny');

    // Moderatör bu arada geçiş hakkını sıfırladıysa bayat deny işi hiçbir çağrı yapmaz.
    $countBeforeReset = count(Http::recorded());
    $pass->forceFill(['joined_at' => null, 'revoked_at' => null, 'is_in_meeting' => false])->save();
    app()->call([new SyncZoomRegistrantStatus($pass->id, 'deny'), 'handle']);
    expect(Http::recorded())->toHaveCount($countBeforeReset);
})->group('TG-ARC-02', 'TG-TST-06');

test('meeting.participant_left ve meeting.ended durumları günceller; 90 günü geçen webhook kayıtları günlük temizlenir', function (): void {
    $memberA = Member::factory()->create();
    $memberB = Member::factory()->create();
    $event = Event::factory()->published()->apiEmbedded('84533445566')
        ->startingAt(Carbon::parse('2026-12-04 18:15:00', 'UTC'), 90)
        ->create();

    $regA = EventRegistration::factory()->for($event)->forMember($memberA)->approved()->create();
    $passA = EventJoinPass::factory()->forRegistration($regA)->create([
        'zoom_registrant_id' => 'reg-left-A',
        'claimed_at' => Carbon::now()->subMinutes(10),
        'joined_at' => Carbon::now()->subMinutes(9),
        'is_in_meeting' => true,
    ]);

    $regB = EventRegistration::factory()->for($event)->forMember($memberB)->approved()->create();
    $passB = EventJoinPass::factory()->forRegistration($regB)->create([
        'zoom_registrant_id' => 'reg-still-B',
        'claimed_at' => Carbon::now()->subMinutes(10),
        'joined_at' => Carbon::now()->subMinutes(9),
        'is_in_meeting' => true,
    ]);

    // participant_left: passA çıktı olarak güncellenir, passB hâlâ odada.
    postSignedZoomWebhook($this, [
        'event' => 'meeting.participant_left',
        'event_ts' => 1796408100000,
        'payload' => [
            'object' => [
                'id' => '84533445566',
                'participant' => [
                    'registrant_id' => 'reg-left-A',
                    'leave_time' => '2026-12-04T18:15:00Z',
                ],
            ],
        ],
    ])->assertOk();

    expect($passA->refresh()->is_in_meeting)->toBeFalse()
        ->and($passA->left_at?->toIso8601String())->toBe('2026-12-04T18:15:00+00:00')
        ->and($passA->status())->toBe(JoinPassStatus::Left)
        ->and($passB->refresh()->is_in_meeting)->toBeTrue();

    // meeting.ended: odada kalan passB de çıktı olur; passA'nın önceki left_at'i korunur.
    postSignedZoomWebhook($this, [
        'event' => 'meeting.ended',
        'event_ts' => 1796411400000,
        'payload' => [
            'object' => [
                'id' => '84533445566',
                'uuid' => 'meeting-uuid-1',
                'end_time' => '2026-12-04T19:10:00Z',
            ],
        ],
    ])->assertOk();

    expect($passB->refresh()->is_in_meeting)->toBeFalse()
        ->and($passB->left_at?->toIso8601String())->toBe('2026-12-04T19:10:00+00:00')
        ->and($passA->refresh()->left_at?->toIso8601String())->toBe('2026-12-04T18:15:00+00:00');

    // 90 gün temizliği ve routes/console.php kaydı.
    ZoomWebhookEvent::query()->create([
        'event_key' => hash('sha256', 'eski-kayit'),
        'event_type' => 'meeting.ended',
        'zoom_meeting_id' => '84533445566',
        'processed_at' => Carbon::now()->subDays(91),
        'created_at' => Carbon::now()->subDays(91),
    ]);

    $scheduled = collect(app(Schedule::class)->events())
        ->first(static fn ($ev): bool => $ev->description === 'zoom-prune-webhooks');

    expect($scheduled)->toBeInstanceOf(CallbackEvent::class)
        ->and(ZoomWebhookEvent::query()->count())->toBe(3);

    $deleted = app(ZoomWebhookProcessor::class)->pruneExpired();
    expect($deleted)->toBe(1)
        ->and(ZoomWebhookEvent::query()->count())->toBe(2);
})->group('TG-ARC-01', 'TG-ARC-02');

test('Editör/Admin panelden canlı katılım rozetlerini görür, Giriş Hakkını Sıfırla (isteğe bağlı e-posta) ve Erişimi İptal Et aksiyonlarını audit_logs ile çalıştırır', function (): void {
    Mail::fake();

    $editor = User::factory()->editor()->create();
    $memberA = Member::factory()->create(['full_name' => 'Fatma Kaya', 'email' => 'fatma.mod@ornek.test']);
    $memberB = Member::factory()->create(['full_name' => 'Ahmet Çelik', 'email' => 'ahmet.mod@ornek.test']);
    $event = Event::factory()->published()->apiEmbedded('84544556677')
        ->startingAt(Carbon::parse('2026-12-04 18:15:00', 'UTC'), 90)
        ->create(['title' => 'Tevhidhâne Moderatör Dersi']);

    $regA = EventRegistration::factory()->for($event)->forMember($memberA)->approved()->create();
    $passA = EventJoinPass::factory()->forRegistration($regA)->create([
        'zoom_registrant_id' => 'reg-mod-A',
        'zoom_join_url' => 'https://us02web.zoom.us/w/84544556677?tk=tk-mod-A',
        'claimed_at' => Carbon::now()->subMinutes(5),
        'joined_at' => Carbon::now()->subMinutes(4),
        'is_in_meeting' => true,
    ]);

    $regB = EventRegistration::factory()->for($event)->forMember($memberB)->approved()->create();

    $this->actingAs($editor);

    // Canlı katılım rozetleri görünür: Odada (memberA) ve Henüz Girmedi (memberB).
    Livewire::test(RegistrationsRelationManager::class, [
        'ownerRecord' => $event,
        'pageClass' => EditEvent::class,
    ])
        ->assertSee('Odada')
        ->assertSee('Henüz Girmedi');

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-mod', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84544556677/registrants/status' => Http::response([], 204),
    ]);

    // 1. Giriş Hakkını Sıfırla + bilgilendirme e-postası gönder
    Livewire::test(RegistrationsRelationManager::class, [
        'ownerRecord' => $event,
        'pageClass' => EditEvent::class,
    ])
        ->callTableAction('giris-hakkini-sifirla', $regA, ['send_email' => true])
        ->assertNotified('Oda giriş hakkı sıfırlandı');

    expect($passA->refresh()->claimed_at)->toBeNull()
        ->and($passA->joined_at)->toBeNull()
        ->and($passA->revoked_at)->toBeNull()
        ->and($passA->is_in_meeting)->toBeFalse()
        ->and($passA->reset_count)->toBe(1);

    Http::assertSent(static fn (Request $request): bool => $request->method() === 'PUT'
        && $request->url() === 'https://api.zoom.us/v2/meetings/84544556677/registrants/status'
        && ($request->data()['action'] ?? null) === 'approve'
        && ($request->data()['registrants'][0]['id'] ?? null) === 'reg-mod-A');

    // JoinPassResetMail gönderildi ve ham Zoom bilgisi sızdırmadı (TG-APP-14).
    $delivery = EmailDelivery::query()->where('type', EmailDeliveryType::JoinReset->value)->sole();
    expect($delivery->status)->toBe(EmailDeliveryStatus::Sent);

    Mail::assertSent(JoinPassResetMail::class, static function (JoinPassResetMail $mail) use ($event): bool {
        $html = $mail->render();

        expect($html)
            ->toContain('Fatma Kaya')
            ->toContain('Tevhidhâne Moderatör Dersi')
            ->toContain('/etkinlikler/tevhidhane/'.$event->slug)
            ->not->toContain(EventFactory::ZOOM_URL)
            ->not->toContain('zoom.us')
            ->not->toContain(EventFactory::ZOOM_PASSCODE)
            ->not->toContain('tk-mod-A');

        return $mail->hasTo('fatma.mod@ornek.test');
    });

    $resetAudit = AuditLog::query()->latest('id')->first();
    expect($resetAudit)->not->toBeNull()
        ->and($resetAudit->summary['action'] ?? null)->toBe('zoom_join_pass_reset')
        ->and(AuditLogPresenter::summary($resetAudit))->toContain('Zoom giriş hakkı sıfırlandı');

    // 2. Erişimi İptal Et: passA hâlâ odadaysa is_in_meeting korunur, modal uyarı gösterir, participant_left ile çıkar.
    $passA->forceFill([
        'claimed_at' => Carbon::now()->subMinutes(2),
        'joined_at' => Carbon::now()->subMinute(),
        'is_in_meeting' => true,
    ])->save();

    Livewire::test(RegistrationsRelationManager::class, [
        'ownerRecord' => $event,
        'pageClass' => EditEvent::class,
    ])
        ->callTableAction('erisimi-iptal-et', $regA)
        ->assertNotified('Oda erişimi iptal edildi')
        ->assertSee('Hâlâ odada');

    expect($passA->refresh()->isRevoked())->toBeTrue()
        ->and($passA->is_in_meeting)->toBeTrue()
        ->and($passA->status())->toBe(JoinPassStatus::Revoked);

    Http::assertSent(static fn (Request $request): bool => $request->method() === 'PUT'
        && ($request->data()['action'] ?? null) === 'deny'
        && ($request->data()['registrants'][0]['id'] ?? null) === 'reg-mod-A');

    $revokeAudit = AuditLog::query()->latest('id')->first();
    expect($revokeAudit)->not->toBeNull()
        ->and($revokeAudit->summary['action'] ?? null)->toBe('zoom_join_pass_revoked')
        ->and(AuditLogPresenter::summary($revokeAudit))->toBe('Zoom oda erişimi iptal edildi');

    // 3. Henüz geçiş hakkı oluşmamış onaylı üyenin (regB) erişimi de iptal edilebilir.
    Livewire::test(RegistrationsRelationManager::class, [
        'ownerRecord' => $event,
        'pageClass' => EditEvent::class,
    ])
        ->callTableAction('erisimi-iptal-et', $regB)
        ->assertNotified('Oda erişimi iptal edildi');

    expect($regB->joinPass()->first()?->isRevoked())->toBeTrue();
})->group('TG-APP-14', 'TG-APP-16', 'TG-SEC-06', 'TG-TST-06');

test('Zoom API hata verirse moderatör sıfırlama/iptal işlemi tehlike bildirimi gösterir ve kaydı bozmaz', function (): void {
    $admin = User::factory()->admin()->create();
    $member = Member::factory()->create();
    $event = Event::factory()->published()->apiEmbedded('84555667788')
        ->startingAt(Carbon::parse('2026-12-04 18:15:00', 'UTC'), 90)
        ->create();
    $reg = EventRegistration::factory()->for($event)->forMember($member)->approved()->create();
    $pass = EventJoinPass::factory()->forRegistration($reg)->create([
        'zoom_registrant_id' => 'reg-err-1',
        'claimed_at' => Carbon::now()->subMinutes(3),
        'joined_at' => Carbon::now()->subMinutes(2),
        'is_in_meeting' => true,
    ]);

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-e', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84555667788/registrants/status' => Http::response(['message' => 'Server Error'], 500),
    ]);

    $this->actingAs($admin);

    Livewire::test(RegistrationsRelationManager::class, [
        'ownerRecord' => $event,
        'pageClass' => EditEvent::class,
    ])
        ->callTableAction('giris-hakkini-sifirla', $reg)
        ->assertNotified('Zoom giriş hakkı sıfırlanamadı')
        ->callTableAction('erisimi-iptal-et', $reg)
        ->assertNotified('Oda erişimi iptal edilemedi');

    expect($pass->refresh()->isLocked())->toBeTrue()
        ->and($pass->isRevoked())->toBeFalse()
        ->and($pass->reset_count)->toBe(0);
})->group('TG-APP-16', 'TG-TST-06');

test('KVKK anonimleştirme akışı Zoom tarafında registrant silme işini kuyruğa alır ve yerel alanları temizler', function (): void {
    Queue::fake();

    $event = Event::factory()->published()->apiEmbedded('84566778899')->create();

    // 1. Üye anonimleştirme (MemberAnonymized → ScrubEventJoinPasses → DeleteZoomRegistrant)
    $member = Member::factory()->create(['full_name' => 'Anonim Üye', 'email' => 'anonim.zoom@ornek.test']);
    $memberReg = EventRegistration::factory()->for($event)->forMember($member)->approved()->create();
    $memberPass = EventJoinPass::factory()->forRegistration($memberReg)->create([
        'zoom_registrant_id' => 'reg-kvkk-member',
        'zoom_join_url' => 'https://us02web.zoom.us/w/84566778899?tk=gizli-tk-member',
        'claimed_at' => Carbon::now()->subMinutes(10),
        'joined_at' => Carbon::now()->subMinutes(9),
    ]);

    app(MemberAnonymizer::class)->anonymize($member);

    $memberPass->refresh();
    expect($memberPass->zoom_join_url)->toBeNull()
        ->and($memberPass->zoom_registrant_id)->toBeNull()
        ->and(DB::table('event_join_passes')->where('id', $memberPass->id)->value('zoom_join_url'))->toBeNull()
        ->and($memberPass->event_id)->toBe($event->id);

    Queue::assertPushed(
        DeleteZoomRegistrant::class,
        static fn (DeleteZoomRegistrant $job): bool => $job->meetingId === '84566778899' && $job->registrantId === 'reg-kvkk-member',
    );

    // 2. Katılımcı anonimleştirme (ParticipantAnonymized → ScrubEventJoinPasses → DeleteZoomRegistrant)
    $memberForParticipant = Member::factory()->create(['full_name' => 'Katılımcı Üye']);
    $participantReg = EventRegistration::factory()->for($event)->phone(8)->approved()->create([
        'member_id' => $memberForParticipant->id,
    ]);
    $participant = Participant::query()->findOrFail($participantReg->participant_id);
    $participantPass = EventJoinPass::factory()->forRegistration($participantReg)->create([
        'zoom_registrant_id' => 'reg-kvkk-part',
        'zoom_join_url' => 'https://us02web.zoom.us/w/84566778899?tk=gizli-tk-part',
    ]);

    app(ParticipantAnonymizer::class)->anonymize($participant);

    $participantPass->refresh();
    expect($participantPass->zoom_join_url)->toBeNull()
        ->and($participantPass->zoom_registrant_id)->toBeNull()
        ->and(DB::table('event_join_passes')->where('id', $participantPass->id)->value('zoom_join_url'))->toBeNull();

    Queue::assertPushed(
        DeleteZoomRegistrant::class,
        static fn (DeleteZoomRegistrant $job): bool => $job->meetingId === '84566778899' && $job->registrantId === 'reg-kvkk-part',
    );

    // 3. DeleteZoomRegistrant kuyruk işi Zoom API DELETE uç noktasını çağırır (204 ve 404 kabul edilir).
    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-kvkk', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84566778899/registrants/reg-kvkk-member' => Http::response([], 204),
        'https://api.zoom.us/v2/meetings/84566778899/registrants/reg-kvkk-part' => Http::response([], 404),
    ]);

    app()->call([new DeleteZoomRegistrant('84566778899', 'reg-kvkk-member'), 'handle']);
    app()->call([new DeleteZoomRegistrant('84566778899', 'reg-kvkk-part'), 'handle']);

    Http::assertSent(static fn (Request $request): bool => $request->method() === 'DELETE'
        && $request->url() === 'https://api.zoom.us/v2/meetings/84566778899/registrants/reg-kvkk-member');
    Http::assertSent(static fn (Request $request): bool => $request->method() === 'DELETE'
        && $request->url() === 'https://api.zoom.us/v2/meetings/84566778899/registrants/reg-kvkk-part');

    // 4. KVKK temizliği sonrası geç gelen participant_joined zoom_registrant_id'yi geri yazmaz.
    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-kvkk-2', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84566778899/registrants/status' => Http::response([], 204),
    ]);

    postSignedZoomWebhook($this, [
        'event' => 'meeting.participant_joined',
        'event_ts' => 1796409999000,
        'payload' => [
            'object' => [
                'id' => '84566778899',
                'participant' => [
                    'registrant_id' => 'reg-kvkk-part',
                    'email' => $participantPass->synthetic_email,
                    'join_time' => '2026-12-04T18:45:00Z',
                ],
            ],
        ],
    ])->assertOk();

    expect($participantPass->refresh()->zoom_registrant_id)->toBeNull();
})->group('TG-SEC-15');

test('webhook işleme sırasında DB hatası olursa claim geri alınır ve Zoom yeniden denemesi kilidi uygular', function (): void {
    $member = Member::factory()->create();
    $event = Event::factory()->published()->apiEmbedded('84577889900')
        ->startingAt(Carbon::parse('2026-12-04 18:15:00', 'UTC'), 90)
        ->create();
    $reg = EventRegistration::factory()->for($event)->forMember($member)->approved()->create();
    $pass = EventJoinPass::factory()->forRegistration($reg)->claimed()->create([
        'zoom_registrant_id' => 'reg-retry-1',
        'zoom_join_url' => 'https://us02web.zoom.us/w/84577889900?tk=tk-retry-1',
    ]);

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-retry', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84577889900/registrants/status' => Http::response([], 204),
    ]);

    $shouldFailOnce = true;
    EventJoinPass::saving(static function () use (&$shouldFailOnce): void {
        if ($shouldFailOnce) {
            $shouldFailOnce = false;

            throw new RuntimeException('Geçici veritabanı yazma hatası');
        }
    });

    $payload = [
        'event' => 'meeting.participant_joined',
        'event_ts' => 1796408500000,
        'payload' => [
            'object' => [
                'id' => '84577889900',
                'participant' => [
                    'registrant_id' => 'reg-retry-1',
                    'email' => $pass->synthetic_email,
                    'join_time' => '2026-12-04T18:20:00Z',
                ],
            ],
        ],
    ];

    try {
        postSignedZoomWebhook($this, $payload)->assertStatus(500);

        // Claim satırı işlemle birlikte geri alındı; geçiş hakkı kilitlenmedi ve deny gönderilmedi.
        expect(ZoomWebhookEvent::query()->count())->toBe(0)
            ->and($pass->refresh()->joined_at)->toBeNull();
        Http::assertNothingSent();

        // Zoom yeniden denediğinde olay işlenir, geçiş hakkı kilitlenir ve deny gönderilir.
        postSignedZoomWebhook($this, $payload)
            ->assertOk()
            ->assertJsonPath('status', ZoomWebhookProcessor::OUTCOME_PROCESSED);

        expect(ZoomWebhookEvent::query()->count())->toBe(1)
            ->and($pass->refresh()->isLocked())->toBeTrue()
            ->and($pass->is_in_meeting)->toBeTrue();

        Http::assertSent(static fn (Request $request): bool => $request->method() === 'PUT'
            && ($request->data()['action'] ?? null) === 'deny');
    } finally {
        EventJoinPass::flushEventListeners();
    }
})->group('TG-ARC-02', 'TG-TST-06');

test('claimWebhookEvent benzersiz anahtar dışındaki QueryException hatalarını yutmaz', function (): void {
    ZoomWebhookEvent::creating(static function (): void {
        throw new QueryException('mariadb', 'insert into zoom_webhook_events', [], new PDOException('SQLSTATE[HY000]: General error: 2006 MySQL server has gone away'));
    });

    try {
        postSignedZoomWebhook($this, [
            'event' => 'meeting.ended',
            'event_ts' => 1796408600000,
            'payload' => [
                'object' => [
                    'id' => '84588990011',
                    'uuid' => 'uuid-db-err',
                ],
            ],
        ])->assertStatus(500);
    } finally {
        ZoomWebhookEvent::flushEventListeners();
    }
})->group('TG-ARC-02');

test('senkron deny 401 yanıtında ikinci OAuth/PUT denemesi yapmadan belirteci siler ve kuyruk yedeğini tetikler', function (): void {
    Queue::fake();

    $member = Member::factory()->create();
    $event = Event::factory()->published()->apiEmbedded('84599001122')
        ->startingAt(Carbon::parse('2026-12-04 18:15:00', 'UTC'), 90)
        ->create();
    $reg = EventRegistration::factory()->for($event)->forMember($member)->approved()->create();
    $pass = EventJoinPass::factory()->forRegistration($reg)->claimed()->create([
        'zoom_registrant_id' => 'reg-401-1',
        'zoom_join_url' => 'https://us02web.zoom.us/w/84599001122?tk=tk-401-1',
    ]);

    // Önbellekte bayat belirteç bulunduğunu simüle et.
    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'stale-token', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84599001122/registrants/status' => Http::response(['message' => 'Invalid access token'], 401),
    ]);

    app(ZoomOAuthTokenProvider::class)->token();
    expect(Http::recorded())->toHaveCount(1);

    postSignedZoomWebhook($this, [
        'event' => 'meeting.participant_joined',
        'event_ts' => 1796408700000,
        'payload' => [
            'object' => [
                'id' => '84599001122',
                'participant' => [
                    'registrant_id' => 'reg-401-1',
                    'email' => $pass->synthetic_email,
                    'join_time' => '2026-12-04T18:22:00Z',
                ],
            ],
        ],
    ])->assertOk();

    // Yalnızca 1 başlangıç OAuth + 1 başarısız PUT gönderildi (senkron 401 yenileme yapılmadı).
    expect(Http::recorded())->toHaveCount(2);
    Queue::assertPushed(SyncZoomRegistrantStatus::class, static fn (SyncZoomRegistrantStatus $job): bool => $job->joinPassId === $pass->id && $job->action === 'deny');
})->group('TG-ARC-02', 'TG-TST-06');

test('sıra dışı gelen participant_left ve participant_joined olayları rozeti Odada durumunda bırakmaz', function (): void {
    $memberA = Member::factory()->create();
    $memberB = Member::factory()->create();
    $event = Event::factory()->published()->apiEmbedded('84512340000')
        ->startingAt(Carbon::parse('2026-12-04 18:15:00', 'UTC'), 90)
        ->create();

    $regA = EventRegistration::factory()->for($event)->forMember($memberA)->approved()->create();
    $passA = EventJoinPass::factory()->forRegistration($regA)->claimed()->create([
        'zoom_registrant_id' => 'reg-ooo-A',
    ]);

    $regB = EventRegistration::factory()->for($event)->forMember($memberB)->approved()->create();
    $passB = EventJoinPass::factory()->forRegistration($regB)->create([
        'zoom_registrant_id' => 'reg-ooo-B',
        'claimed_at' => Carbon::parse('2026-12-04 18:18:00', 'UTC'),
        'joined_at' => Carbon::parse('2026-12-04 18:20:00', 'UTC'),
        'is_in_meeting' => true,
    ]);

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-ooo', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84512340000/registrants/status' => Http::response([], 204),
    ]);

    // 1. passA için participant_left (18:20) önce, participant_joined (18:10) sonra gelir.
    postSignedZoomWebhook($this, [
        'event' => 'meeting.participant_left',
        'event_ts' => 1796408400000,
        'payload' => [
            'object' => [
                'id' => '84512340000',
                'participant' => [
                    'registrant_id' => 'reg-ooo-A',
                    'leave_time' => '2026-12-04T18:20:00Z',
                ],
            ],
        ],
    ])->assertOk();

    postSignedZoomWebhook($this, [
        'event' => 'meeting.participant_joined',
        'event_ts' => 1796407800000,
        'payload' => [
            'object' => [
                'id' => '84512340000',
                'participant' => [
                    'registrant_id' => 'reg-ooo-A',
                    'email' => $passA->synthetic_email,
                    'join_time' => '2026-12-04T18:10:00Z',
                ],
            ],
        ],
    ])->assertOk();

    $passA->refresh();
    expect($passA->joined_at?->toIso8601String())->toBe('2026-12-04T18:10:00+00:00')
        ->and($passA->left_at?->toIso8601String())->toBe('2026-12-04T18:20:00+00:00')
        ->and($passA->is_in_meeting)->toBeFalse()
        ->and($passA->status())->toBe(JoinPassStatus::Left);

    Http::assertSent(static fn (Request $request): bool => $request->method() === 'PUT'
        && ($request->data()['action'] ?? null) === 'deny'
        && ($request->data()['registrants'][0]['id'] ?? null) === 'reg-ooo-A');

    // 2. passB için önceki oturumdan bayat participant_left (18:15 < joined_at 18:20) is_in_meeting'i bozmaz.
    postSignedZoomWebhook($this, [
        'event' => 'meeting.participant_left',
        'event_ts' => 1796408100000,
        'payload' => [
            'object' => [
                'id' => '84512340000',
                'participant' => [
                    'registrant_id' => 'reg-ooo-B',
                    'leave_time' => '2026-12-04T18:15:00Z',
                ],
            ],
        ],
    ])->assertOk();

    $passB->refresh();
    expect($passB->is_in_meeting)->toBeTrue()
        ->and($passB->left_at)->toBeNull();
})->group('TG-ARC-02');

test('SyncZoomRegistrantStatus::failed uyarı günlüğü yazar ve zoom-webhook hız sınırı yüksektir', function (): void {
    Log::spy();

    $job = new SyncZoomRegistrantStatus(42, 'deny');
    $job->failed(ZoomException::apiFailed('katılımcı durum güncelleme', 503));

    Log::shouldHaveReceived('warning')->once()->withArgs(static fn (string $message, array $context): bool => str_contains($message, 'başarısız oldu')
        && ($context['event_join_pass_id'] ?? null) === 42
        && ($context['action'] ?? null) === 'deny'
        && ($context['status'] ?? null) === 503);

    expect(SecurityServiceProvider::RATE_LIMITS['zoom-webhook'])->toBe(3000);
})->group('TG-ARC-02', 'TG-SEC-10');
