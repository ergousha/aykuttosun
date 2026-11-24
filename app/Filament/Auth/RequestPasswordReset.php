<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;
use Illuminate\Support\Facades\Password;

/**
 * Parola sıfırlama bağlantısı isteği (TG-SEC-03). IP başına "password-reset" hız sınırı (TG-SEC-10).
 * Kayıtlı olmayan adres veya kısa sürede tekrarlanan istek için de "gönderildi" iletisi gösterilir; yanıt
 * hesabın varlığını belli etmez.
 */
class RequestPasswordReset extends BaseRequestPasswordReset
{
    use UsesNamedRateLimiter;

    public const string RATE_LIMITER = 'password-reset';

    protected static function rateLimiterName(): string
    {
        return self::RATE_LIMITER;
    }

    protected function getFailureNotification(string $status): ?Notification
    {
        $this->form->fill();

        return $this->getSentNotification(Password::RESET_LINK_SENT);
    }
}
