<?php

declare(strict_types=1);

use App\Domain\Settings\Settings;
use App\Domain\Zoom\SyntheticEmail;
use App\Domain\Zoom\ZoomMode;
use App\Domain\Zoom\ZoomSettings;
use App\Filament\Resources\Events\Pages\EditEvent;
use App\Filament\Resources\Events\RelationManagers\RegistrationsRelationManager;
use App\Models\AuditLog;
use App\Models\Event;
use App\Models\EventJoinPass;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Models\User;
use App\Providers\SecurityServiceProvider;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Livewire\Livewire;
use Tests\Support\Events\EventFixtures;

/*
| 15 dk öncesi Katıl butonu, GET .../katil (hak tüketmez, WebView, manual_shared) ve
| POST .../katil/oturum (atomik 409 kilidi, JIT Registrant + sentetik KVKK e-posta, HS256 JWT) (#66).
*/

function configureZoomSettings(int $windowMinutes = 15): void
{
    $settings = app(Settings::class);
    $settings->set(ZoomSettings::ENABLED, true);
    $settings->set(ZoomSettings::ACCOUNT_ID, 'acc-join', encrypted: true);
    $settings->set(ZoomSettings::CLIENT_ID, 'cli-join', encrypted: true);
    $settings->set(ZoomSettings::CLIENT_SECRET, 'sec-join', encrypted: true);
    $settings->set(ZoomSettings::HOST_USER_ID, 'me');
    $settings->set(ZoomSettings::SDK_CLIENT_ID, 'sdk-key-join', encrypted: true);
    $settings->set(ZoomSettings::SDK_CLIENT_SECRET, 'sdk-secret-join-123456', encrypted: true);
    $settings->set(ZoomSettings::JOIN_WINDOW_MINUTES, $windowMinutes);
}

beforeEach(function (): void {
    Carbon::setTestNow(Carbon::parse('2026-12-04 18:00:00', 'UTC'));
    EventFixtures::consent();
    configureZoomSettings(15);
});

afterEach(function (): void {
    Carbon::setTestNow();
});

test('onaylı üye 15 dk öncesinde bekleme bilgisini, 15 dk içinde Tevhidhâne kartı, detay ve /hesabim da aktif Katıl butonunu görür', function (): void {
    $member = Member::factory()->create(['full_name' => 'Fatma Kaya', 'email' => 'fatma@ornek.test']);
    $event = Event::factory()->published()->apiEmbedded('84511223344')
        ->startingAt(Carbon::parse('2026-12-04 18:30:00', 'UTC'), 90)
        ->create(['title' => 'Cuma Tevhidhâne Dersi']);
    EventRegistration::factory()->for($event)->forMember($member)->approved()->create();

    // 30 dk kala: bekleme bilgisi görünür, aktif Katıl butonu henüz yok.
    foreach (['/etkinlikler/tevhidhane', $event->path(), '/hesabim'] as $url) {
        $html = (string) $this->actingAs($member, 'member')->get($url)->assertOk()->getContent();
        expect($html)->toContain('15 dakika önce açılacaktır')
            ->not->toContain('data-test="tevhidhane-katil"')
            ->not->toContain('data-test="uyelik-basvuru-katil"');
    }

    // 15 dk kala: aktif Katıl butonu üç ekranda da görünür.
    Carbon::setTestNow(Carbon::parse('2026-12-04 18:15:00', 'UTC'));

    $listHtml = (string) $this->actingAs($member, 'member')->get('/etkinlikler/tevhidhane')->assertOk()->getContent();
    $detailHtml = (string) $this->actingAs($member, 'member')->get($event->path())->assertOk()->getContent();
    $accountHtml = (string) $this->actingAs($member, 'member')->get('/hesabim')->assertOk()->getContent();

    expect($listHtml)->toContain('data-test="tevhidhane-katil"')->toContain($event->path().'/katil')
        ->and($detailHtml)->toContain('data-test="tevhidhane-katil"')->toContain($event->path().'/katil')
        ->and($accountHtml)->toContain('data-test="uyelik-basvuru-katil"')->toContain($event->path().'/katil');
})->group('TG-APP-14');

test('GET .../katil hakkı tüketmez, pencere öncesi geri sayım ve WebView uyarısı gösterir', function (): void {
    $member = Member::factory()->create(['full_name' => 'Mehmet Demir']);
    $event = Event::factory()->published()->apiEmbedded('84511223355')
        ->startingAt(Carbon::parse('2026-12-04 18:30:00', 'UTC'), 90)
        ->create();
    EventRegistration::factory()->for($event)->forMember($member)->approved()->create();

    // Misafir ve doğrulanmamış üye erişemez.
    $this->get($event->path().'/katil')->assertRedirect(route('site.uyelik.giris'));
    $unverified = Member::factory()->unverified()->create();
    $this->actingAs($unverified, 'member')->get($event->path().'/katil')->assertRedirect(route('site.uyelik.dogrula'));

    // Erken geliş: geri sayım, no-store, noindex, geçiş hakkı tüketilmez.
    $early = $this->actingAs($member, 'member')
        ->get($event->path().'/katil')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    expect((string) $early->getContent())->toContain('data-test="zoom-durum-erken"')
        ->toContain('15 dakika önce')
        ->and(EventJoinPass::query()->count())->toBe(0);

    // Pencere içinde WebView tespiti: hakkı yakmadan Safari/Chrome uyarısı.
    Carbon::setTestNow(Carbon::parse('2026-12-04 18:20:00', 'UTC'));
    $webview = $this->actingAs($member, 'member')
        ->withHeader('User-Agent', 'Mozilla/5.0 (iPhone; CPU iPhone OS 18_0 like Mac OS X) Instagram 310.0')
        ->get($event->path().'/katil')
        ->assertOk();

    expect((string) $webview->getContent())->toContain('data-test="zoom-webview-uyari"')
        ->toContain('Safari veya Chrome ile Açın')
        ->toContain('data-test="zoom-baglanti-kopyala"')
        ->and(EventJoinPass::query()->count())->toBe(0);

    // Normal tarayıcıda karşılama ekranı gelir, SharedArrayBuffer uyarısı yer almaz ve GET hak tüketmez.
    $ready = $this->actingAs($member, 'member')
        ->withHeader('User-Agent', 'Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Chrome/130.0.0.0 Safari/537.36')
        ->get($event->path().'/katil')
        ->assertOk();

    expect((string) $ready->getContent())->toContain('data-test="zoom-oda-karsilama"')
        ->toContain('Mehmet Demir')
        ->not->toContain('data-test="zoom-sab-uyari"')
        ->and(EventJoinPass::query()->count())->toBe(0);
})->group('TG-APP-14', 'TG-SEC-09');

test('POST .../katil/oturum sentetik KVKK e-posta ile JIT kayıt açar, HS256 JWT döner ve girip çıktıktan sonra sınırsız yeniden girişe izin verir', function (): void {
    $member = Member::factory()->create([
        'full_name' => 'Zeynep Şahin',
        'email' => 'gercek.zeynep@ornek.test',
        'phone_e164' => '+905551112233',
    ]);
    $event = Event::factory()->published()->apiEmbedded('84577889900')
        ->startingAt(Carbon::parse('2026-12-04 18:10:00', 'UTC'), 90)
        ->create(['zoom_passcode' => 'oda-sifre-99']);
    EventRegistration::factory()->for($event)->forMember($member)->approved()->create();

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'jit-tok-1', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84577889900/registrants' => Http::response([
            'registrant_id' => 'reg-zoom-abc123',
            'join_url' => 'https://us02web.zoom.us/w/84577889900?tk=tek-kullanimlik-tk-987&pwd=x',
        ], 201),
    ]);

    $first = $this->actingAs($member, 'member')
        ->postJson($event->path().'/katil/oturum')
        ->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private');

    $json = $first->json();
    expect($json['sdkKey'])->toBe('sdk-key-join')
        ->and($json['meetingNumber'])->toBe('84577889900')
        ->and($json['passcode'])->toBe('oda-sifre-99')
        ->and($json['tk'])->toBe('tek-kullanimlik-tk-987')
        ->and($json['userName'])->toBe('Zeynep Şahin')
        ->and(SyntheticEmail::isSynthetic((string) $json['userEmail']))->toBeTrue();

    // JWT HS256 doğrulaması: role = 0, exp = iat + 1800, tokenExp = iat + 1800.
    $jwtParts = explode('.', (string) $json['signature']);
    expect($jwtParts)->toHaveCount(3);
    $padded = strtr($jwtParts[1], '-_', '+/');
    $padded .= str_repeat('=', (4 - strlen($padded) % 4) % 4);
    /** @var array<string, mixed> $claims */
    $claims = json_decode((string) base64_decode($padded, true), true, 512, JSON_THROW_ON_ERROR);
    expect($claims['role'])->toBe(0)
        ->and($claims['mn'])->toBe('84577889900')
        ->and($claims['exp'])->toBe($claims['iat'] + 1800)
        ->and($claims['tokenExp'])->toBe($claims['iat'] + 1800);

    // Zoom'a gerçek e-posta veya telefon KESİNLİKLE gitmez (KVKK).
    Http::assertSent(static function (Request $request): bool {
        if ($request->url() !== 'https://api.zoom.us/v2/meetings/84577889900/registrants') {
            return false;
        }

        $body = $request->data();
        $serialized = json_encode($body);

        return SyntheticEmail::isSynthetic((string) ($body['email'] ?? ''))
            && ($body['first_name'] ?? '') === 'Zeynep'
            && ($body['last_name'] ?? '') === 'Şahin'
            && ! str_contains((string) $serialized, 'gercek.zeynep@ornek.test')
            && ! str_contains((string) $serialized, '5551112233');
    });

    // zoom_join_url veritabanında şifreli saklanır (TG-CFG-09).
    $pass = EventJoinPass::query()->sole();
    $rawJoinUrl = (string) DB::table('event_join_passes')->where('id', $pass->id)->value('zoom_join_url');
    expect($pass->claimed_at)->not->toBeNull()
        ->and($pass->zoom_registrant_id)->toBe('reg-zoom-abc123')
        ->and($rawJoinUrl)->not->toContain('tek-kullanimlik-tk-987');

    // Henüz odaya gerçekten girilmediyse (joined_at = null) tekrar POST idempotenttir:
    // saklı tk yeniden kullanılır, yeni addRegistrant çağrısı yapılmaz (Zoom 3/gün sınırını korur) ve taze JWT döner.
    Carbon::setTestNow(Carbon::parse('2026-12-04 18:01:00', 'UTC'));
    $retry = $this->actingAs($member, 'member')
        ->postJson($event->path().'/katil/oturum')
        ->assertOk();

    expect($retry->json('tk'))->toBe('tek-kullanimlik-tk-987')
        ->and($retry->json('signature'))->not->toBe($json['signature']);

    Http::assertSentCount(2); // 1 OAuth + 1 registrant, yeniden denemede 0 yeni Zoom isteği.

    // Üye toplantıya girip çıktıktan sonra da (joined_at / left_at dolu olsa dahi) tekrar giriş serbesttir;
    // saklı tk yeniden kullanılır ve yeni addRegistrant çağrısı yapılmaz (#75).
    $pass->forceFill([
        'joined_at' => Carbon::now()->subMinute(),
        'left_at' => Carbon::now(),
        'is_in_meeting' => false,
    ])->save();

    Carbon::setTestNow(Carbon::parse('2026-12-04 18:02:00', 'UTC'));
    $rejoin = $this->actingAs($member, 'member')
        ->postJson($event->path().'/katil/oturum')
        ->assertOk();

    expect($rejoin->json('tk'))->toBe('tek-kullanimlik-tk-987')
        ->and($rejoin->json('signature'))->not->toBe($retry->json('signature'));

    Http::assertSentCount(2);

    // GET .../katil hazır karşılama ekranını gösterir; Tevhidhâne kartı, detay ve /hesabim aktif Katıl butonunu korur.
    $this->actingAs($member, 'member')
        ->get($event->path().'/katil')
        ->assertOk()
        ->assertSee('data-test="zoom-oda-karsilama"', false);

    foreach (['/etkinlikler/tevhidhane', $event->path(), '/hesabim'] as $url) {
        $html = (string) $this->actingAs($member, 'member')->get($url)->assertOk()->getContent();
        expect($html)->toMatch('/data-test="(tevhidhane-katil|uyelik-basvuru-katil)"/');
    }
})->group('TG-APP-14', 'TG-CFG-09', 'TG-TST-06');

test('Zoom API geçici hata verirse giriş hakkı yanmaz ve üyeye yönetim hata metni sızmaz', function (): void {
    $member = Member::factory()->create();
    $event = Event::factory()->published()->apiEmbedded('84500009999')
        ->startingAt(Carbon::parse('2026-12-04 18:10:00', 'UTC'), 90)
        ->create();
    EventRegistration::factory()->for($event)->forMember($member)->approved()->create();

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['reason' => 'Invalid client'], 401),
    ]);

    $response = $this->actingAs($member, 'member')
        ->postJson($event->path().'/katil/oturum')
        ->assertStatus(503);

    expect((string) $response->json('message'))
        ->not->toContain('Account ID')
        ->not->toContain('Zoom Ayarları')
        ->and(EventJoinPass::query()->sole()->claimed_at)->toBeNull();
})->group('TG-TST-06', 'TG-SEC-13');

test('onaysız üye Zoom yapılandırılmamış olsa bile 503 yerine 403 alır ve hız sınırı üye bazlıdır', function (): void {
    $unapproved = Member::factory()->create();
    $memberA = Member::factory()->create();
    $memberB = Member::factory()->create();
    $event = Event::factory()->published()->apiEmbedded('84500008888')
        ->startingAt(Carbon::parse('2026-12-04 18:10:00', 'UTC'), 90)
        ->create();
    $regA = EventRegistration::factory()->for($event)->forMember($memberA)->approved()->create();
    EventJoinPass::factory()->forRegistration($regA)->revoked()->create();
    EventRegistration::factory()->for($event)->forMember($memberB)->approved()->create();

    app(Settings::class)->set(ZoomSettings::ENABLED, false);
    $this->actingAs($unapproved, 'member')
        ->postJson($event->path().'/katil/oturum')
        ->assertStatus(403);

    // Hız sınırı üye bazlıdır: aynı IP'deki ikinci üye birinci üyenin kotasından etkilenmez.
    configureZoomSettings(15);

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-rate', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84500008888/registrants' => Http::response([
            'registrant_id' => 'reg-b',
            'join_url' => 'https://us02web.zoom.us/w/84500008888?tk=tk-member-b',
        ], 201),
    ]);

    $limit = SecurityServiceProvider::RATE_LIMITS['zoom-session'];
    for ($i = 0; $i < $limit; $i++) {
        $this->actingAs($memberA, 'member')->postJson($event->path().'/katil/oturum')->assertStatus(409);
    }

    $this->actingAs($memberA, 'member')->postJson($event->path().'/katil/oturum')->assertStatus(429);
    $this->actingAs($memberB, 'member')->postJson($event->path().'/katil/oturum')->assertOk();
})->group('TG-SEC-10', 'TG-APP-14');

test('panelde Erişimi Yeniden Aç aksiyonu iptal edilmiş erişimi açar, reset_count artırır ve denetim kaydı yazar', function (): void {
    $editor = User::factory()->editor()->create();
    $member = Member::factory()->create();
    $event = Event::factory()->published()->apiEmbedded('84500007777')
        ->startingAt(Carbon::parse('2026-12-04 18:10:00', 'UTC'), 90)
        ->create();
    $reg = EventRegistration::factory()->for($event)->forMember($member)->approved()->create();
    $pass = EventJoinPass::factory()->forRegistration($reg)->revoked()->create([
        'zoom_registrant_id' => 'reg-reset-1',
        'zoom_join_url' => 'https://us02web.zoom.us/w/84500007777?tk=sakli-tk-reset',
        'claimed_at' => Carbon::now()->subMinutes(5),
        'joined_at' => Carbon::now()->subMinutes(4),
        'is_in_meeting' => false,
    ]);

    $this->actingAs($editor);

    Http::fake([
        'https://zoom.us/oauth/token*' => Http::response(['access_token' => 'tok-reset', 'expires_in' => 3600], 200),
        'https://api.zoom.us/v2/meetings/84500007777/registrants/status' => Http::response([], 204),
    ]);

    Livewire::test(RegistrationsRelationManager::class, [
        'ownerRecord' => $event,
        'pageClass' => EditEvent::class,
    ])
        ->callTableAction('erisimi-yeniden-ac', $reg)
        ->assertNotified('Oda erişimi yeniden açıldı');

    Http::assertSent(static fn (Request $request): bool => $request->method() === 'PUT'
        && $request->url() === 'https://api.zoom.us/v2/meetings/84500007777/registrants/status'
        && ($request->data()['action'] ?? null) === 'approve');

    $pass->refresh();
    expect($pass->revoked_at)->toBeNull()
        ->and($pass->reset_count)->toBe(1)
        ->and($pass->zoom_registrant_id)->toBe('reg-reset-1');

    $audit = AuditLog::query()->latest('id')->first();
    expect($audit?->summary['action'] ?? null)->toBe('zoom_join_pass_reset');

    // Yeniden açma sonrası üye saklı tk ile yeni addRegistrant çağrısı olmadan tekrar oturum açabilir.
    $this->actingAs($member, 'member')
        ->postJson($event->path().'/katil/oturum')
        ->assertOk()
        ->assertJsonPath('tk', 'sakli-tk-reset');

    Http::assertSentCount(2); // Yalnızca yeniden açma sırasındaki OAuth + approve isteği; yeni addRegistrant yok.
})->group('TG-APP-16', 'TG-SEC-06');

test('manual_shared acil durum yedeği yalnızca onaylı üyeye pencere içinde toplantı bağlantısı sunar', function (): void {
    $approvedMember = Member::factory()->create();
    $unapprovedMember = Member::factory()->create();
    $event = Event::factory()->published()
        ->startingAt(Carbon::parse('2026-12-04 18:10:00', 'UTC'), 90)
        ->create([
            'zoom_mode' => ZoomMode::ManualShared,
            'zoom_url' => 'https://us02web.zoom.us/j/89911223344?pwd=Yedek',
        ]);
    EventRegistration::factory()->for($event)->forMember($approvedMember)->approved()->create();

    // Onaysız üye bağlantıyı göremez.
    $unapprovedHtml = (string) $this->actingAs($unapprovedMember, 'member')
        ->get($event->path().'/katil')
        ->assertOk()
        ->getContent();
    expect($unapprovedHtml)->toContain('data-test="zoom-durum-onaysiz"')
        ->not->toContain('89911223344');

    // Onaylı üye pencere içinde yedek bağlantıyı görür.
    $approvedHtml = (string) $this->actingAs($approvedMember, 'member')
        ->get($event->path().'/katil')
        ->assertOk()
        ->getContent();
    expect($approvedHtml)->toContain('data-test="zoom-manuel-yedek"')
        ->toContain('https://us02web.zoom.us/j/89911223344?pwd=Yedek');

    // manual_shared etkinlikte POST .../oturum reddedilir.
    $this->actingAs($approvedMember, 'member')
        ->postJson($event->path().'/katil/oturum')
        ->assertStatus(422);
})->group('TG-DB-02', 'TG-APP-14');

test('iptal edilmiş, bitmiş ve erişimi iptal edilmiş durumlar açık Türkçe ekran ve hız sınırı döner', function (): void {
    $member = Member::factory()->create();

    $cancelled = Event::factory()->published()->apiEmbedded('84510000001')->cancelled()->create();
    $ended = Event::factory()->published()->apiEmbedded('84510000002')->past()->create();
    $active = Event::factory()->published()->apiEmbedded('84510000003')
        ->startingAt(Carbon::parse('2026-12-04 18:05:00', 'UTC'), 90)
        ->create();
    $reg = EventRegistration::factory()->for($active)->forMember($member)->approved()->create();
    EventJoinPass::factory()->forRegistration($reg)->revoked()->create();

    $this->actingAs($member, 'member')->get($cancelled->path().'/katil')
        ->assertOk()->assertSee('Bu etkinlik iptal edilmiştir.');

    $this->actingAs($member, 'member')->get($ended->path().'/katil')
        ->assertOk()->assertSee('Bu etkinlik sona ermiştir.');

    $this->actingAs($member, 'member')->get($active->path().'/katil')
        ->assertOk()->assertSee('Oda erişiminiz iptal edilmiştir');
    $this->actingAs($member, 'member')->postJson($active->path().'/katil/oturum')
        ->assertStatus(409);

    // Hız sınırı (StrictThrottle:zoom-session).
    $limit = SecurityServiceProvider::RATE_LIMITS['zoom-session'];
    for ($i = 0; $i < $limit; $i++) {
        $this->actingAs($member, 'member')->postJson($active->path().'/katil/oturum');
    }

    $this->actingAs($member, 'member')->postJson($active->path().'/katil/oturum')
        ->assertStatus(429);
})->group('TG-SEC-10');
