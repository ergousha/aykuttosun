<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Publishing\ContentStatus;
use App\Models\AuditLog;
use App\Models\BlockedEmail;
use App\Models\ConsentText;
use App\Models\Member;
use App\Models\Page;
use App\Models\User;
use App\Notifications\ResetMemberPassword;
use App\Notifications\VerifyMemberEmail;
use App\Providers\SecurityServiceProvider;
use App\Support\Http\Turnstile;
use Database\Seeders\Modules\EtkinlikSeeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\URL;

beforeEach(function (): void {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    $this->seed(EtkinlikSeeder::class);
    Page::query()->where('slug', 'aydinlatma-metni')->update([
        'status' => ContentStatus::Published->value,
        'published_at' => Carbon::now()->subDay(),
    ]);
});

function memberRegisterPayload(array $overrides = []): array
{
    return [
        'ad_soyad' => 'Ayşe Yılmaz',
        'eposta' => 'Ayse.Yilmaz@Ornek.TEST',
        'parola' => 'Guvenli-Uye-Parola-2026!',
        'parola_confirmation' => 'Guvenli-Uye-Parola-2026!',
        'sehir' => 'İstanbul',
        'ulke' => 'TR',
        'telefon' => '0555 000 00 01',
        'onay' => '1',
        'onay_surumu' => ConsentText::current()?->version ?? 'v1',
        'web_sitesi' => '',
        Turnstile::FIELD => Turnstile::FAKE_PASSING_TOKEN,
        ...$overrides,
    ];
}

test('kayıt, e-posta doğrulama ve panel izolasyonu tam çalışır', function (): void {
    Notification::fake();

    $get = $this->get('/kayit')->assertOk();
    $get->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect((string) $get->headers->get('Cache-Control'))->toContain('no-store')
        ->and($get->getContent())->toContain('data-test="uyelik-kayit-formu"')
        ->toContain('data-test="aydinlatma-metni-baglantisi"');

    $this->post('/kayit', memberRegisterPayload())
        ->assertRedirect('/eposta-dogrula');

    $member = Member::query()->where('email', 'ayse.yilmaz@ornek.test')->sole();

    expect($member->full_name)->toBe('Ayşe Yılmaz')
        ->and($member->city)->toBe('İstanbul')
        ->and($member->phone_e164)->toBe('+905550000001')
        ->and($member->consent_version)->toBe(ConsentText::current()?->version)
        ->and($member->consented_at)->not->toBeNull()
        ->and($member->hasVerifiedEmail())->toBeFalse();

    $this->assertAuthenticatedAs($member, 'member');
    $this->assertGuest('web');

    // Tam panel izolasyonu: Member hesabı /panel'e kesinlikle erişemez.
    $this->get('/panel')->assertRedirect('/panel/login');
    $this->get('/panel/users')->assertRedirect('/panel/login');

    $verifyUrl = null;
    Notification::assertSentTo($member, VerifyMemberEmail::class, function (VerifyMemberEmail $notification) use ($member, &$verifyUrl): bool {
        $verifyUrl = $notification->verificationUrl($member);

        return true;
    });

    expect($verifyUrl)->toBeString();

    // Bozuk imza reddedilir.
    $this->get('/eposta-dogrula/'.$member->id.'/'.hash('sha256', (string) $member->email))->assertForbidden();

    // İmzalı bağlantı e-postayı doğrular.
    $this->get((string) $verifyUrl)->assertRedirect('/etkinlikler/tevhidhane');
    expect($member->fresh()->hasVerifiedEmail())->toBeTrue();
})->group('TG-SEC-01', 'TG-SEC-07', 'TG-SEC-14');

test('kayıt formu bal küpü, Turnstile, eski KVKK sürümü, engellenen ve mükerrer e-postayı reddeder', function (): void {
    Notification::fake();

    // Bal küpü dolu
    $this->post('/kayit', memberRegisterPayload(['web_sitesi' => 'https://bot.test']))
        ->assertRedirect('/kayit')
        ->assertSessionHasErrors('kayit');

    // Turnstile başarısız
    $this->post('/kayit', memberRegisterPayload([Turnstile::FIELD => Turnstile::FAKE_FAILING_TOKEN]))
        ->assertRedirect('/kayit')
        ->assertSessionHasErrors('kayit');

    // Eski onay sürümü
    $this->post('/kayit', memberRegisterPayload(['onay_surumu' => 'v999']))
        ->assertRedirect('/kayit')
        ->assertSessionHasErrors('onay');

    // Engellenen e-posta
    BlockedEmail::factory()->create(['email' => 'engelli@ornek.test']);
    $this->post('/kayit', memberRegisterPayload(['eposta' => 'ENGELLI@ornek.test']))
        ->assertRedirect('/kayit')
        ->assertSessionHasErrors('eposta');

    // Mükerrer e-posta
    Member::factory()->create(['email' => 'varolan@ornek.test']);
    $this->post('/kayit', memberRegisterPayload(['eposta' => 'varolan@ornek.test']))
        ->assertRedirect('/kayit')
        ->assertSessionHasErrors('eposta');

    expect(Member::query()->count())->toBe(1);
    Notification::assertNothingSent();
})->group('TG-SEC-07', 'TG-SEC-14');

test('kayıt sayfası gerçek Turnstile sürücüsünde AllowBotChallenge CSP ekini alır; ana sayfa etkilenmez', function (): void {
    config(['services.turnstile.driver' => 'cloudflare', 'services.turnstile.site_key' => '1x00000000000000000000AA']);

    $kayitCsp = (string) $this->get('/kayit')->assertOk()->headers->get('Content-Security-Policy');
    $home = $this->get('/')->assertOk();
    $homeCsp = (string) $home->headers->get('Content-Security-Policy');

    expect($kayitCsp)->toContain('challenges.cloudflare.com')
        ->and($homeCsp)->not->toContain('challenges.cloudflare.com')
        ->and($home->headers->get('X-Page-Cache'))->toBe('MISS');
})->group('TG-SEC-09', 'TG-APP-24');

test('kayıt hız sınırı StrictThrottle ile uygulanır', function (): void {
    $limit = SecurityServiceProvider::RATE_LIMITS['member-register'];

    foreach (range(1, $limit) as $ignored) {
        $this->post('/kayit', [])->assertStatus(302);
    }

    $this->post('/kayit', [])->assertStatus(429);
})->group('TG-SEC-10');

test('giriş kademeli kilitleme uygular, engelli hesapları reddeder ve panel denetim günlüğünü kirletmez', function (): void {
    $member = Member::factory()->create([
        'email' => 'uye@ornek.test',
        'password' => 'Dogru-Uye-Parola-2026!',
    ]);

    $threshold = (int) config('security.login_throttle.threshold', 5);

    for ($i = 1; $i < $threshold; $i++) {
        $this->post('/giris', ['eposta' => 'uye@ornek.test', 'parola' => 'yanlis-parola-0000'])
            ->assertRedirect('/giris')
            ->assertSessionHasErrors('eposta');
    }

    // Eşik aşıldığında kilitlenir ve doğru parola bile bekleme süresince reddedilir.
    $this->post('/giris', ['eposta' => 'uye@ornek.test', 'parola' => 'yanlis-parola-0000'])
        ->assertRedirect('/giris')
        ->assertSessionHasErrors('eposta');

    $this->post('/giris', ['eposta' => 'uye@ornek.test', 'parola' => 'Dogru-Uye-Parola-2026!'])
        ->assertRedirect('/giris')
        ->assertSessionHasErrors('eposta');

    $this->assertGuest('member');
    expect(AuditLog::query()->where('action', AuditAction::LoginFailed)->count())->toBe(0);

    // Bekleme süresi geçince doğru parola ile giriş yapılır ve hedeflenen sayfaya yönlenir.
    $this->travel(2)->minutes();

    $this->post('/giris', [
        'eposta' => 'uye@ornek.test',
        'parola' => 'Dogru-Uye-Parola-2026!',
        'hedef' => '/hesabim',
    ])->assertRedirect('/hesabim');

    $this->assertAuthenticatedAs($member, 'member');
    expect($member->fresh()->last_login_at)->not->toBeNull();

    // Çıkış
    $this->post('/cikis')->assertRedirect('/giris');
    $this->assertGuest('member');

    // Engellenen e-posta ile giriş yapılamaz.
    BlockedEmail::factory()->create(['email' => 'uye@ornek.test']);
    $this->post('/giris', ['eposta' => 'uye@ornek.test', 'parola' => 'Dogru-Uye-Parola-2026!'])
        ->assertRedirect('/giris')
        ->assertSessionHasErrors('eposta');
    $this->assertGuest('member');
})->group('TG-SEC-02', 'TG-SEC-06');

test('parola sıfırlama akışı member_password_reset_tokens kullanır ve diğer açık oturumları sonlandırır', function (): void {
    Notification::fake();

    $member = Member::factory()->create([
        'email' => 'sifirla@ornek.test',
        'password' => 'Eski-Guvenli-Parola-2026!',
    ]);
    $oldRemember = $member->remember_token;

    // Var olmayan e-posta için de aynı nötr ileti döner (hesap varlığını sızdırmaz).
    $this->post('/parola-sifirla', ['eposta' => 'yok@ornek.test'])
        ->assertRedirect('/parola-sifirla')
        ->assertSessionHas('uyelik.basari', __('passwords.sent'));
    Notification::assertNothingSent();

    $this->post('/parola-sifirla', ['eposta' => 'sifirla@ornek.test'])
        ->assertRedirect('/parola-sifirla')
        ->assertSessionHas('uyelik.basari', __('passwords.sent'));

    Notification::assertSentTo($member, ResetMemberPassword::class);

    $token = Password::broker('members')->createToken($member);
    $this->get('/parola-sifirla/'.$token.'?email=sifirla@ornek.test')->assertOk();

    $this->post('/parola-sifirla/'.$token, [
        'token' => $token,
        'eposta' => 'sifirla@ornek.test',
        'parola' => 'Yeni-Guvenli-Parola-2026!',
        'parola_confirmation' => 'Yeni-Guvenli-Parola-2026!',
    ])->assertRedirect('/giris')->assertSessionHas('uyelik.basari', __('passwords.reset'));

    $member->refresh();
    expect($member->remember_token)->not->toBe($oldRemember);

    // Eski parolayla oturumu olan bir tarayıcı yeni istekte oturumdan düşer.
    $this->actingAs($member, 'member')
        ->withSession(['member_auth.password_hash' => 'eski-hash'])
        ->get('/hesabim')
        ->assertRedirect('/giris');

    $this->assertGuest('member');
})->group('TG-SEC-03', 'TG-SEC-04');

test('doğrulama e-postası yeniden gönderilebilir ve misafir cihazda imzalı link doğrulama yapar', function (): void {
    Notification::fake();

    $member = Member::factory()->unverified()->create(['email' => 'dogrula@ornek.test']);

    $this->actingAs($member, 'member')
        ->get('/eposta-dogrula')
        ->assertOk()
        ->assertSee('dogrula@ornek.test');

    $this->actingAs($member, 'member')
        ->post('/eposta-dogrula/yeniden-gonder')
        ->assertSessionHas('uyelik.basari');

    Notification::assertSentTo($member, VerifyMemberEmail::class);

    // Misafir oturumda imzalı link ile doğrulama
    auth('member')->logout();
    $signed = URL::temporarySignedRoute('site.uyelik.dogrula.onayla', now()->addMinutes(30), [
        'id' => $member->id,
        'hash' => hash('sha256', (string) $member->email),
    ]);

    $this->get($signed)->assertRedirect('/giris')->assertSessionHas('uyelik.basari');
    expect($member->fresh()->hasVerifiedEmail())->toBeTrue();
})->group('TG-SEC-07');

test('panel oturumu ile üye oturumu birbirini etkilemez', function (): void {
    $admin = User::factory()->admin()->create();
    $member = Member::factory()->create();

    $this->actingAs($admin, 'web')
        ->actingAs($member, 'member')
        ->get('/hesabim')
        ->assertOk();

    $this->actingAs($admin, 'web')
        ->actingAs($member, 'member')
        ->get('/panel')
        ->assertOk();
})->group('TG-SEC-01');
