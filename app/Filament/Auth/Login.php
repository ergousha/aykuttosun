<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Domain\Security\LockoutSchedule;
use App\Models\User;
use App\Support\Auth\LoginReservation;
use App\Support\Auth\LoginThrottle;
use Filament\Actions\Action;
use Filament\Auth\Http\Responses\Contracts\LoginResponse;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Schema;
use Filament\Support\Components\Attributes\Exposed;
use Filament\Support\Components\Attributes\Unexposed;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Validation\ValidationException;

/**
 * Panel giriş sayfası (docs/uygulama-plani.md §4.8):
 * - Kademeli hatalı giriş koruması, hesap ve IP bazında (TG-SEC-02, App\Support\Auth\LoginThrottle).
 *   Bekleme süresince doğru parola da reddedilir; ileti hesabın varlığını belli etmez. Deneme parola denetiminden
 *   önce sayılır ve parola doğruysa geri alınır; eşzamanlı istekler beklemeyi aşamaz (K-BD-02).
 * - IP başına dakikalık "login" hız sınırı (TG-SEC-10).
 * - "Beni hatırla" yoktur: 12 saatlik (720 dk) hareketsizlik sınırını (TG-SEC-04) aşan kalıcı giriş çerezi verilmez.
 * Başarılı/başarısız giriş ve çıkış denetim kaydına SecurityServiceProvider'daki olay dinleyicileriyle yazılır.
 */
class Login extends BaseLogin
{
    use UsesNamedRateLimiter;

    public const string RATE_LIMITER = 'login';

    /** Bu istekte parola denetiminden önce sayılan deneme (TG-SEC-02, K-BD-02); yalnızca istek boyunca yaşar. */
    private ?LoginReservation $pendingAttempt = null;

    #[Exposed]
    public function authenticate(): ?LoginResponse
    {
        // Önceki istek oturumu zaten açtıysa (ör. OTP 6. hanede otomatik gönderildikten sonra yönlendirme
        // tamamlanmadan kullanıcı "Girişi doğrula"ya veya Enter'a bastıysa), kodu tekrar doğrulayıp replay
        // korumasına takılma (#91).
        if (Filament::auth()->check()) {
            return app(LoginResponse::class);
        }

        // Çok adımlı doğrulama kodu ayrı bir giriş denemesi değildir; Filament'in kendi hız sınırı uygulanır.
        if ($this->isSubmittingMultiFactorChallenge()) {
            return parent::authenticate();
        }

        $throttle = app(LoginThrottle::class);
        $reservation = $throttle->reserve($this->submittedEmail(), request()->ip());

        if ($reservation->isRejected()) {
            app(AuditLogger::class)->log(
                AuditAction::LoginFailed,
                summary: ['reason' => 'locked'],
                user: User::query()->where('email', $this->submittedEmail())->first(),
            );

            $this->throwLockoutException($reservation->lockedFor);
        }

        $this->pendingAttempt = $reservation;

        try {
            return parent::authenticate();
        } finally {
            $this->releasePendingAttempt($throttle);
        }
    }

    #[Unexposed]
    public function form(Schema $schema): Schema
    {
        return $schema->components([
            $this->getEmailFormComponent(),
            $this->getPasswordFormComponent(),
        ]);
    }

    #[Unexposed]
    public function getSubheading(): string|Htmlable|null
    {
        if (filled($this->userUndertakingMultiFactorAuthentication)) {
            return 'Giriş yapmaya devam etmek için doğrulama uygulamanızdaki 6 haneli kodu girin; 6. hane girildiğinde doğrulama otomatik başlar.';
        }

        return parent::getSubheading();
    }

    /** Senaryo testleri öğeleri yalnızca data-test ile seçer (TG-TST-04, tests/senaryolar/README.md). */
    protected function getEmailFormComponent(): Component
    {
        return $this->withDataTest(parent::getEmailFormComponent(), 'giris-eposta');
    }

    protected function getPasswordFormComponent(): Component
    {
        return $this->withDataTest(parent::getPasswordFormComponent(), 'giris-parola');
    }

    protected function getAuthenticateFormAction(): Action
    {
        return parent::getAuthenticateFormAction()->extraAttributes(['data-test' => 'giris-gonder']);
    }

    protected static function rateLimiterName(): string
    {
        return self::RATE_LIMITER;
    }

    protected function throwFailureValidationException(): never
    {
        $reservation = $this->pendingAttempt;
        $this->pendingAttempt = null;

        $seconds = $reservation instanceof LoginReservation
            ? $reservation->lockoutSeconds
            : app(LoginThrottle::class)->recordFailure($this->submittedEmail(), request()->ip());

        if ($seconds > 0) {
            $this->throwLockoutException($seconds);
        }

        parent::throwFailureValidationException();
    }

    /**
     * Parola yanlışsa throwFailureValidationException() denemeyi üstlenmiş ve alanı boşaltmıştır. Hâlâ bekleyen bir
     * deneme varsa parola doğrudur (giriş veya çok adımlı doğrulama adımı) ya da deneme parola denetimine
     * ulaşmamıştır (form doğrulaması, hız sınırı): sayılan geri alınır.
     */
    private function releasePendingAttempt(LoginThrottle $throttle): void
    {
        $reservation = $this->pendingAttempt;
        $this->pendingAttempt = null;

        if ($reservation instanceof LoginReservation) {
            $throttle->release($reservation);
        }
    }

    private function throwLockoutException(int $seconds): never
    {
        throw ValidationException::withMessages([
            'data.email' => __('auth.lockout', ['minutes' => LockoutSchedule::remainingMinutes($seconds)]),
        ]);
    }

    private function withDataTest(Component $component, string $name): Component
    {
        return $component instanceof TextInput ? $component->extraInputAttributes(['data-test' => $name]) : $component;
    }

    private function submittedEmail(): string
    {
        $email = $this->data['email'] ?? '';

        return is_string($email) ? $email : '';
    }
}
