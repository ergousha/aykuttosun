<?php

declare(strict_types=1);

use App\Domain\Members\Totp;
use App\Events\MemberAnonymized;
use App\Models\Member;
use App\Support\Members\MemberMfaManager;
use App\Support\Members\MemberSession;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

beforeEach(function (): void {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
});

test('üye /hesabim üzerinden profilini ve parolasını güncelleyebilir; diğer açık oturumlar kapanır', function (): void {
    $member = Member::factory()->create([
        'full_name' => 'Mehmet Demir',
        'email' => 'mehmet@ornek.test',
        'password' => 'Eski-Parola-Guvenli-2026!',
        'city' => 'Konya',
    ]);

    $this->actingAs($member, 'member')
        ->get('/hesabim')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('Mehmet Demir');

    // Profil güncelleme
    $this->actingAs($member, 'member')
        ->post('/hesabim/profil', [
            'ad_soyad' => 'Mehmet Ali Demir',
            'sehir' => 'Ankara',
            'ulke' => 'TR',
            'telefon' => '0555 000 00 02',
        ])
        ->assertRedirect('/hesabim')
        ->assertSessionHas('uyelik.basari');

    $member->refresh();
    expect($member->full_name)->toBe('Mehmet Ali Demir')
        ->and($member->city)->toBe('Ankara')
        ->and($member->phone_e164)->toBe('+905550000002');

    // Parola güncelleme: mevcut oturum açık kalır, eski remember_token yenilenir.
    $oldRemember = $member->remember_token;

    $this->actingAs($member, 'member')
        ->post('/hesabim/parola', [
            'mevcut_parola' => 'Eski-Parola-Guvenli-2026!',
            'parola' => 'Yeni-Parola-Guvenli-2026!',
            'parola_confirmation' => 'Yeni-Parola-Guvenli-2026!',
        ])
        ->assertRedirect('/hesabim')
        ->assertSessionHas('uyelik.basari');

    $member->refresh();
    expect(Hash::check('Yeni-Parola-Guvenli-2026!', $member->password))->toBeTrue()
        ->and($member->remember_token)->not->toBe($oldRemember);

    // Mevcut oturum güncel hash'i taşıdığı için açık kalır.
    $this->get('/hesabim')->assertOk();
})->group('TG-SEC-01', 'TG-SEC-04');

test('üye /hesabim üzerinden isteğe bağlı TOTP MFA kurabilir, girişte kullanabilir ve kapatabilir', function (): void {
    $member = Member::factory()->create([
        'email' => 'mfa@ornek.test',
        'password' => 'Mfa-Guvenli-Parola-2026!',
    ]);

    // 1. Kurulumu başlat
    $this->actingAs($member, 'member')
        ->post('/hesabim/mfa/baslat')
        ->assertRedirect('/hesabim#guvenlik-mfa');

    $secret = session(MemberMfaManager::SETUP_SECRET_KEY);
    expect($secret)->toBeString();

    $page = $this->actingAs($member, 'member')->get('/hesabim')->assertOk();
    expect($page->getContent())
        ->toContain('data-test="uyelik-mfa-qr"')
        ->toContain('<svg ')
        ->not->toContain('chart.googleapis.com')
        ->not->toContain('qrserver.com');

    // 2. Yanlış kodla kurulum tamamlanmaz
    $this->actingAs($member, 'member')
        ->post('/hesabim/mfa/etkinlestir', ['kod' => '000000'])
        ->assertRedirect('/hesabim#guvenlik-mfa');
    expect($member->fresh()->hasMfaEnabled())->toBeFalse();

    // 3. Doğru TOTP kodu ile etkinleştirilir ve gizli anahtar/kurtarma kodları DB'de şifreli saklanır
    $validCode = Totp::codeAt((string) $secret, now()->getTimestamp());

    $response = $this->actingAs($member, 'member')
        ->post('/hesabim/mfa/etkinlestir', ['kod' => $validCode])
        ->assertRedirect('/hesabim#guvenlik-mfa')
        ->assertSessionHas(MemberMfaManager::FLASH_RECOVERY_CODES);

    $recoveryCodes = session(MemberMfaManager::FLASH_RECOVERY_CODES);
    $member->refresh();

    expect($member->hasMfaEnabled())->toBeTrue()
        ->and($recoveryCodes)->toBeArray()->toHaveCount(8);

    $rawRow = DB::table('members')->where('id', $member->id)->first();
    expect((string) ($rawRow->mfa_secret ?? ''))->not->toContain((string) $secret)
        ->and((string) ($rawRow->mfa_recovery_codes ?? ''))->not->toContain($recoveryCodes[0]);

    // 4. Çıkış yapıp yeniden giriş: önce MFA ekranına gider, TOTP koduyla giriş tamamlanır
    $this->post('/cikis')->assertRedirect('/giris');

    $this->post('/giris', ['eposta' => 'mfa@ornek.test', 'parola' => 'Mfa-Guvenli-Parola-2026!'])
        ->assertRedirect('/giris/dogrulama');
    $this->assertGuest('member');

    $this->get('/giris/dogrulama')->assertOk();
    $this->post('/giris/dogrulama', ['kod' => '999999'])
        ->assertRedirect('/giris/dogrulama')
        ->assertSessionHasErrors('kod');
    $this->assertGuest('member');

    $this->post('/giris/dogrulama', ['kod' => Totp::codeAt((string) $secret, now()->getTimestamp())])
        ->assertRedirect('/etkinlikler/tevhidhane');
    $this->assertAuthenticatedAs($member, 'member');

    // 5. Kurtarma kodu tek kullanımlıktır
    $this->post('/cikis');
    $this->post('/giris', ['eposta' => 'mfa@ornek.test', 'parola' => 'Mfa-Guvenli-Parola-2026!'])
        ->assertRedirect('/giris/dogrulama');

    $usedRecovery = $recoveryCodes[0];
    $this->post('/giris/dogrulama', ['kod' => $usedRecovery])
        ->assertRedirect('/etkinlikler/tevhidhane')
        ->assertSessionHas('uyelik.bilgi');

    expect($member->fresh()->recoveryCodes())->toHaveCount(7)
        ->and($member->fresh()->recoveryCodes())->not->toContain($usedRecovery);

    // Aynı kurtarma kodu ikinci kez çalışmaz
    $this->post('/cikis');
    $this->post('/giris', ['eposta' => 'mfa@ornek.test', 'parola' => 'Mfa-Guvenli-Parola-2026!']);
    $this->post('/giris/dogrulama', ['kod' => $usedRecovery])
        ->assertRedirect('/giris/dogrulama')
        ->assertSessionHasErrors('kod');

    // 6. Yeniden giriş yapıp kurtarma kodlarını yenile ve MFA'yı kapat
    $this->post('/giris/dogrulama', ['kod' => Totp::codeAt((string) $secret, now()->getTimestamp())])
        ->assertRedirect('/etkinlikler/tevhidhane');

    $this->post('/hesabim/mfa/kurtarma-kodlari', ['mevcut_parola' => 'Mfa-Guvenli-Parola-2026!'])
        ->assertRedirect('/hesabim#guvenlik-mfa')
        ->assertSessionHas(MemberMfaManager::FLASH_RECOVERY_CODES);
    expect($member->fresh()->recoveryCodes())->toHaveCount(8);

    $this->post('/hesabim/mfa/kapat', ['mevcut_parola' => 'Mfa-Guvenli-Parola-2026!'])
        ->assertRedirect('/hesabim#guvenlik-mfa');
    expect($member->fresh()->hasMfaEnabled())->toBeFalse();

    // MFA kapandıktan sonra standart giriş çalışır
    $this->post('/cikis');
    $this->post('/giris', ['eposta' => 'mfa@ornek.test', 'parola' => 'Mfa-Guvenli-Parola-2026!'])
        ->assertRedirect('/etkinlikler/tevhidhane');
    $this->assertAuthenticatedAs($member, 'member');
})->group('TG-SEC-05', 'TG-SEC-09');

test('üye kendi hesabını /hesabim/sil ile kalıcı olarak anonimleştirebilir', function (): void {
    Event::fake([MemberAnonymized::class]);

    $member = Member::factory()->withMfa()->create([
        'full_name' => 'Silinecek Üye',
        'email' => 'sil@ornek.test',
        'password' => 'Silme-Parolasi-Guvenli-2026!',
        'city' => 'İzmir',
        'phone_e164' => '+905550000003',
    ]);

    DB::table('member_password_reset_tokens')->insert([
        'email' => 'sil@ornek.test',
        'token' => 'test-token',
        'created_at' => now(),
    ]);

    // Yanlış parolayla reddedilir
    $this->actingAs($member, 'member')
        ->post('/hesabim/sil', ['mevcut_parola' => 'yanlis-parola'])
        ->assertSessionHasErrorsIn('hesap_sil', 'mevcut_parola');

    expect($member->fresh()->isAnonymized())->toBeFalse();

    // Doğru parolayla anonimleştirilir ve oturum kapatılır
    $this->actingAs($member, 'member')
        ->post('/hesabim/sil', ['mevcut_parola' => 'Silme-Parolasi-Guvenli-2026!'])
        ->assertRedirect('/giris')
        ->assertSessionHas('uyelik.basari');

    $this->assertGuest('member');

    $member->refresh();
    expect($member->isAnonymized())->toBeTrue()
        ->and($member->full_name)->toBeNull()
        ->and($member->email)->toBeNull()
        ->and($member->city)->toBeNull()
        ->and($member->phone_e164)->toBeNull()
        ->and($member->mfa_secret)->toBeNull()
        ->and($member->mfa_recovery_codes)->toBeNull()
        ->and($member->mfa_confirmed_at)->toBeNull()
        ->and($member->is_active)->toBeFalse()
        ->and(DB::table('member_password_reset_tokens')->where('email', 'sil@ornek.test')->exists())->toBeFalse();

    Event::assertDispatched(MemberAnonymized::class, fn (MemberAnonymized $event): bool => $event->memberId === $member->id);
})->group('TG-SEC-15');

test('parola değişikliğinde veritabanı sürücüsündeki diğer üye oturumları silinir', function (): void {
    config(['session.driver' => 'database']);

    $member = Member::factory()->create(['password' => 'Oturum-Eski-Parola-2026!']);
    $guardKey = auth('member')->getName();
    $payload = base64_encode(serialize([$guardKey => $member->id, MemberSession::PASSWORD_HASH_KEY => $member->password]));

    DB::table('sessions')->insert([
        ['id' => 'uye-oturum-1', 'user_id' => null, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => $payload, 'last_activity' => time()],
        ['id' => 'uye-oturum-2', 'user_id' => null, 'ip_address' => '127.0.0.1', 'user_agent' => 'test', 'payload' => $payload, 'last_activity' => time()],
    ]);

    $member->update(['password' => 'Oturum-Yeni-Parola-2026!']);

    expect(DB::table('sessions')->whereIn('id', ['uye-oturum-1', 'uye-oturum-2'])->count())->toBe(0);
})->group('TG-SEC-03', 'TG-SEC-04');
