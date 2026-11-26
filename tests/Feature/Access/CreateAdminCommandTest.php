<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;

test('yonetici:olustur seçeneklerle etkin admin oluşturur ve denetime yazar', function (): void {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    $this->artisan('yonetici:olustur', [
        '--ad' => 'Aykut Tosun',
        '--eposta' => 'Yonetici@Ornek.Test',
        '--parola' => 'guclu-ve-uzun-bir-parola-1',
    ])
        ->expectsOutputToContain('Yönetici hesabı oluşturuldu: Aykut Tosun (yonetici@ornek.test).')
        ->expectsOutputToContain('TOTP iki adımlı doğrulamayı etkinleştirin')
        ->assertSuccessful();

    $user = User::query()->where('email', 'yonetici@ornek.test')->firstOrFail();

    expect($user->name)->toBe('Aykut Tosun')
        ->and($user->isAdmin())->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull()
        ->and($user->canAccessPanel(Filament::getPanel('panel')))->toBeTrue()
        ->and(Hash::info($user->password)['algoName'])->toBe('argon2id')
        ->and(Hash::check('guclu-ve-uzun-bir-parola-1', $user->password))->toBeTrue()
        ->and(AuditLog::query()->where('action', AuditAction::Create)->where('auditable_type', User::class)->where('auditable_id', $user->id)->exists())->toBeTrue();
})->group('TG-APP-01', 'TG-SEC-01', 'TG-TST-10');

test('yonetici:olustur etkileşimli sorularla da admin oluşturur', function (): void {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    $this->artisan('yonetici:olustur')
        ->expectsQuestion('Ad Soyad', 'İlk Yönetici')
        ->expectsQuestion('E-posta', 'ilk@ornek.test')
        ->expectsQuestion('Parola (en az 12 karakter)', 'etkilesimli-guclu-parola-1')
        ->assertSuccessful();

    $user = User::query()->where('email', 'ilk@ornek.test')->firstOrFail();

    expect($user->isAdmin())->toBeTrue()
        ->and($user->is_active)->toBeTrue()
        ->and($user->email_verified_at)->not->toBeNull();
})->group('TG-APP-01', 'TG-SEC-01', 'TG-TST-10');

test('yonetici:olustur kısa veya sızıntıda yer alan parolayı reddeder', function (): void {
    $hash = strtoupper(sha1('sizdirilmis-parola-123'));
    Http::fake(['api.pwnedpasswords.com/range/*' => Http::response(substr($hash, 5).':42')]);

    $this->artisan('yonetici:olustur', [
        '--ad' => 'Kısa Parola',
        '--eposta' => 'kisa@ornek.test',
        '--parola' => 'kisa123',
    ])->assertFailed();

    $this->artisan('yonetici:olustur', [
        '--ad' => 'Sızdırılmış Parola',
        '--eposta' => 'sizinti@ornek.test',
        '--parola' => 'sizdirilmis-parola-123',
    ])->assertFailed();

    expect(User::query()->count())->toBe(0);
})->group('TG-APP-01', 'TG-SEC-01', 'TG-TST-10');

test('yonetici:olustur geçersiz veya yinelenen e-postayı reddeder', function (): void {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
    User::factory()->admin()->create(['email' => 'varolan@ornek.test']);

    $this->artisan('yonetici:olustur', [
        '--ad' => 'Geçersiz',
        '--eposta' => 'gecersiz-eposta',
        '--parola' => 'guclu-ve-uzun-bir-parola-1',
    ])->assertFailed();

    $this->artisan('yonetici:olustur', [
        '--ad' => 'Tekrar',
        '--eposta' => 'VAROLAN@ornek.test',
        '--parola' => 'guclu-ve-uzun-bir-parola-1',
    ])
        ->expectsOutputToContain('zaten var')
        ->assertFailed();

    expect(User::query()->count())->toBe(1);
})->group('TG-APP-01', 'TG-SEC-01', 'TG-TST-10');
