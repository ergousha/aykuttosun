<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Filament\Auth\RequestPasswordReset;
use App\Filament\Auth\ResetPassword;
use App\Models\AuditLog;
use App\Models\User;
use Filament\Auth\Notifications\ResetPassword as ResetPasswordNotification;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);
});

function resetPasswordWith(User $user, string $token, string $password): Testable
{
    return Livewire::test(ResetPassword::class, ['email' => $user->email, 'token' => $token])
        ->fillForm(['password' => $password, 'passwordConfirmation' => $password])
        ->call('resetPassword');
}

test('sıfırlama bağlantısı e-postayla gönderilir; yanıt hesabın varlığını belli etmez', function (): void {
    Notification::fake();
    $user = User::factory()->editor()->create(['email' => 'editor@ornek.test']);

    Livewire::test(RequestPasswordReset::class)->fillForm(['email' => 'editor@ornek.test'])->call('request');
    FilamentNotification::assertNotified(__('passwords.sent'));

    Livewire::test(RequestPasswordReset::class)->fillForm(['email' => 'kayitsiz@ornek.test'])->call('request');
    FilamentNotification::assertNotified(__('passwords.sent'));

    Notification::assertSentTo($user, ResetPasswordNotification::class, fn (ResetPasswordNotification $notification): bool => str_contains($notification->url, '/panel/password-reset/reset') && str_contains($notification->url, 'signature='));
    Notification::assertSentTimes(ResetPasswordNotification::class, 1);
})->group('TG-SEC-03');

test('devre dışı kullanıcıya sıfırlama bağlantısı gönderilmez', function (): void {
    Notification::fake();
    User::factory()->editor()->inactive()->create(['email' => 'pasif@ornek.test']);

    Livewire::test(RequestPasswordReset::class)->fillForm(['email' => 'pasif@ornek.test'])->call('request');

    Notification::assertNothingSent();
})->group('TG-SEC-03');

test('bağlantı tek kullanımlıktır; sıfırlama sonrası tüm oturumlar kapanır', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->editor()->create(['remember_token' => 'eski-hatirla-belirteci']);
    $other = User::factory()->editor()->create();

    foreach ([[$user, 'oturum-a'], [$user, 'oturum-b'], [$other, 'oturum-c']] as [$owner, $id]) {
        DB::table('sessions')->insert(['id' => $id, 'user_id' => $owner->id, 'payload' => '', 'last_activity' => time()]);
    }

    $token = Password::broker()->createToken($user);

    resetPasswordWith($user, $token, 'yepyeni-guvenli-parola')->assertHasNoFormErrors();
    $user->refresh();

    expect(Hash::check('yepyeni-guvenli-parola', $user->password))->toBeTrue()
        ->and($user->getRememberToken())->not->toBe('eski-hatirla-belirteci')
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['oturum-c'])
        ->and(DB::table('password_reset_tokens')->where('email', $user->email)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('action', AuditAction::Update)->where('auditable_id', $user->id)->latest('id')->first()?->summary)
        ->toBe(['fields' => ['password']]);

    // Aynı bağlantı ikinci kez kullanılamaz.
    resetPasswordWith($user, $token, 'baska-bir-guvenli-parola');
    FilamentNotification::assertNotified(__('passwords.token'));
    expect(Hash::check('yepyeni-guvenli-parola', $user->refresh()->password))->toBeTrue();
})->group('TG-SEC-03');

test('bağlantı 60 dakika geçerlidir', function (): void {
    $user = User::factory()->editor()->create(['password' => 'eski-guvenli-parola']);
    $token = Password::broker()->createToken($user);

    expect(config('auth.passwords.users.expire'))->toBe(60);

    $this->travel(61)->minutes();
    resetPasswordWith($user, $token, 'yepyeni-guvenli-parola');

    FilamentNotification::assertNotified(__('passwords.token'));
    expect(Hash::check('eski-guvenli-parola', $user->refresh()->password))->toBeTrue();
})->group('TG-SEC-03');

test('yeni parola da parola kurallarına uyar', function (): void {
    $user = User::factory()->editor()->create();
    $token = Password::broker()->createToken($user);

    resetPasswordWith($user, $token, 'kisa')->assertHasFormErrors(['password']);
})->group('TG-SEC-01', 'TG-SEC-03');
