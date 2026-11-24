<?php

declare(strict_types=1);

namespace App\Filament\Auth;

use Filament\Auth\Pages\PasswordReset\RequestPasswordReset as BaseRequestPasswordReset;
use Filament\Notifications\Notification;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Routing\UrlGenerator;
use Illuminate\Support\Facades\Password;

/**
 * Parola sıfırlama bağlantısı isteği (TG-SEC-03). IP başına "password-reset" hız sınırı (TG-SEC-10).
 * Kayıtlı olmayan adres veya kısa sürede tekrarlanan istek için de "gönderildi" iletisi gösterilir; yanıt
 * hesabın varlığını belli etmez.
 *
 * E-postadaki bağlantı isteğin Host başlığından değil APP_URL kökünden üretilir (K-BD-03): sahte Host ile istenen
 * bağlantı saldırganın alan adına gitmez. Kök yalnızca bu işlem süresince zorlanır; site başka bir adla (ör. www)
 * açıldığında sayfanın kendi bağlantıları ve varlıkları etkilenmez.
 */
class RequestPasswordReset extends BaseRequestPasswordReset
{
    use UsesNamedRateLimiter;

    public const string RATE_LIMITER = 'password-reset';

    public function request(): void
    {
        $url = app(UrlGenerator::class);
        $root = app(Config::class)->get('app.url');

        if (! is_string($root) || $root === '') {
            parent::request();

            return;
        }

        $url->forceRootUrl($root);
        $url->forceScheme(parse_url($root, PHP_URL_SCHEME) ?: 'https');

        try {
            parent::request();
        } finally {
            $url->forceRootUrl(null);
            $url->forceScheme(app(Config::class)->get('security.force_https') === true ? 'https' : null);
        }
    }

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
