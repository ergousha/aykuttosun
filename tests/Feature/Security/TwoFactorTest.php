<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Filament\Auth\Login;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Auth\MultiFactor\App\AppAuthentication;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('panel'));
});

/**
 * @return array{0: User, 1: string, 2: list<string>}
 */
function adminWithTwoFactor(): array
{
    $provider = AppAuthentication::make();
    $admin = User::factory()->admin()->create(['email' => 'yonetici@ornek.test', 'password' => 'dogru-parola-12345']);
    $secret = $provider->generateSecret();
    $codes = $provider->generateRecoveryCodes();

    $provider->saveSecret($admin, $secret);
    $provider->saveRecoveryCodes($admin, $codes);

    return [$admin->refresh(), $secret, $codes];
}

function passwordStep(): Testable
{
    return Livewire::test(Login::class)
        ->fillForm(['email' => 'yonetici@ornek.test', 'password' => 'dogru-parola-12345'])
        ->call('authenticate')
        ->assertHasNoFormErrors();
}

test('panelde TOTP uygulama doğrulaması ve kurtarma kodları etkin; Yönetici profilinden kurulur', function (): void {
    $panel = Filament::getPanel('panel');
    $admin = User::factory()->admin()->create();

    expect(array_keys($panel->getMultiFactorAuthenticationProviders()))->toBe(['app'])
        ->and($panel->getMultiFactorAuthenticationProviders()['app'])->toBeInstanceOf(AppAuthentication::class)
        ->and($panel->getMultiFactorAuthenticationProviders()['app']->isRecoverable())->toBeTrue()
        ->and($panel->hasProfile())->toBeTrue();

    $this->actingAs($admin)->get('/panel/profile')->assertOk()->assertSee('Doğrulama uygulaması');
})->group('TG-SEC-05');

test('iki adımlı doğrulaması açık Yönetici, paroladan sonra uygulama kodu girmeden giriş yapamaz', function (): void {
    [$admin, $secret] = adminWithTwoFactor();

    $component = passwordStep();
    $this->assertGuest();

    $component->set('data.multiFactor.app.code', '000000')->call('authenticate');
    $this->assertGuest();

    $component->set('data.multiFactor.app.code', AppAuthentication::make()->getCurrentCode($admin, $secret))
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($admin);
    expect(AuditLog::query()->where('action', AuditAction::Login)->where('user_id', $admin->id)->exists())->toBeTrue();
})->group('TG-SEC-05');

test('kurtarma kodu bir kez kullanılabilir', function (): void {
    [$admin, , $codes] = adminWithTwoFactor();

    passwordStep()
        ->set('data.multiFactor.app.useRecoveryCode', true)
        ->set('data.multiFactor.app.recoveryCode', $codes[0])
        ->call('authenticate')
        ->assertHasNoErrors();

    $this->assertAuthenticatedAs($admin);
    expect($admin->refresh()->getAppAuthenticationRecoveryCodes())->toHaveCount(count($codes) - 1);
})->group('TG-SEC-05');

test('gizli anahtar ve kurtarma kodları veritabanında açık metin olarak durmaz', function (): void {
    [$admin, $secret, $codes] = adminWithTwoFactor();
    $row = (array) DB::table('users')->where('id', $admin->id)->first();

    expect($row['app_authentication_secret'])->not->toContain($secret)
        ->and($row['app_authentication_recovery_codes'])->not->toContain($codes[0])
        ->and($admin->toArray())->not->toHaveKeys(['app_authentication_secret', 'app_authentication_recovery_codes'])
        ->and(AuditLog::query()->where('auditable_id', $admin->id)->where('action', AuditAction::Update)->get()->pluck('summary')->toJson())
        ->not->toContain($secret);
})->group('TG-SEC-05');
