<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use Filament\Auth\Pages\PasswordReset\ResetPassword as BaseResetPassword;

/**
 * Yeni parola belirleme (TG-SEC-03). Bağlantı tek kullanımlıktır ve 60 dakika geçerlidir
 * (config/auth.php passwords.users.expire). Parola değişince kullanıcının tüm oturumları kapatılır
 * (App\Support\Auth\SessionTerminator). IP başına "password-reset" hız sınırı (TG-SEC-10).
 */
class ResetPassword extends BaseResetPassword
{
    use UsesNamedRateLimiter;

    protected static function rateLimiterName(): string
    {
        return RequestPasswordReset::RATE_LIMITER;
    }
}
