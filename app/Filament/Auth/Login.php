<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Security\LockoutSchedule;
use App\Models\User;
use App\Support\Auth\LoginThrottle;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Validation\ValidationException;

/**
 * Panel giriş sayfası (docs/uygulama-plani.md §4.8):
 * - Kademeli hatalı giriş koruması, hesap ve IP bazında (TG-SEC-02, App\Support\Auth\LoginThrottle).
 *   Bekleme süresince doğru parola da reddedilir; ileti hesabın varlığını belli etmez.
 * - IP başına dakikalık "login" hız sınırı (TG-SEC-10).
 * - "Beni hatırla" yoktur: 30 dakikalık hareketsizlik sınırını (TG-SEC-04) aşan kalıcı giriş çerezi verilmez.
 * Başarılı/başarısız giriş ve çıkış denetim kaydına SecurityServiceProvider'daki olay dinleyicileriyle yazılır.
 */
class Login extends BaseLogin
{
    use UsesNamedRateLimiter;

    public const string RATE_LIMITER = 'login';

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        if (! $this->isSubmittingMultiFactorChallenge()) {
            $seconds = app(LoginThrottle::class)->lockedFor($this->submittedEmail(), request()->ip());

            if ($seconds > 0) {
                app(AuditLogger::class)->log(
                    AuditAction::LoginFailed,
                    summary: ['reason' => 'locked'],
                    user: User::query()->where('email', $this->submittedEmail())->first(),
                );

                $this->throwLockoutException($seconds);
            }
        }

        return parent::authenticate();
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
        ]);
    }

    protected static function rateLimiterName(): string
    {
        return self::RATE_LIMITER;
    }

    protected function throwFailureValidationException(): never
    {
        $seconds = app(LoginThrottle::class)->recordFailure($this->submittedEmail(), request()->ip());

        if ($seconds > 0) {
            $this->throwLockoutException($seconds);
        }

        parent::throwFailureValidationException();
    }

    private function throwLockoutException(int $seconds): never
    {
        throw ValidationException::withMessages([
            'data.email' => __('auth.lockout', ['minutes' => LockoutSchedule::remainingMinutes($seconds)]),
        ]);
    }

    private function submittedEmail(): string
    {
        $email = $this->data['email'] ?? '';

        return is_string($email) ? $email : '';
    }
}
