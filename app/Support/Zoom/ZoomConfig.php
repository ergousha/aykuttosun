<?php

declare(strict_types=1);

namespace App\Support\Zoom;

use App\Domain\Settings\Settings;
use App\Domain\Zoom\ZoomJoinWindow;
use App\Domain\Zoom\ZoomSettings;
use Illuminate\Contracts\Config\Repository as Config;

/**
 * Zoom yapılandırması (#66, TG-CFG-09):
 * Önce veritabanındaki şifreli `settings` tablosunu okur; boşsa `config/services.php` (.env) yedeğine düşer.
 */
final readonly class ZoomConfig
{
    public function __construct(
        private Settings $settings,
        private Config $config,
    ) {}

    public function isEnabled(): bool
    {
        if ($this->settings->has(ZoomSettings::ENABLED)) {
            return $this->settings->bool(ZoomSettings::ENABLED);
        }

        return (bool) $this->config->get('services.zoom.enabled', false);
    }

    public function accountId(): string
    {
        return $this->secretOrFallback(ZoomSettings::ACCOUNT_ID, 'services.zoom.account_id');
    }

    public function clientId(): string
    {
        return $this->secretOrFallback(ZoomSettings::CLIENT_ID, 'services.zoom.client_id');
    }

    public function clientSecret(): string
    {
        return $this->secretOrFallback(ZoomSettings::CLIENT_SECRET, 'services.zoom.client_secret');
    }

    public function hostUserId(): string
    {
        $fromDb = trim($this->settings->string(ZoomSettings::HOST_USER_ID));

        if ($fromDb !== '') {
            return $fromDb;
        }

        $fromEnv = $this->config->get('services.zoom.host_user_id');

        return is_string($fromEnv) && trim($fromEnv) !== '' ? trim($fromEnv) : 'me';
    }

    public function sdkClientId(): string
    {
        return $this->secretOrFallback(ZoomSettings::SDK_CLIENT_ID, 'services.zoom.sdk_client_id');
    }

    public function sdkClientSecret(): string
    {
        return $this->secretOrFallback(ZoomSettings::SDK_CLIENT_SECRET, 'services.zoom.sdk_client_secret');
    }

    public function webhookSecretToken(): string
    {
        return $this->secretOrFallback(ZoomSettings::WEBHOOK_SECRET_TOKEN, 'services.zoom.webhook_secret_token');
    }

    public function hasWebhookSecret(): bool
    {
        return $this->webhookSecretToken() !== '';
    }

    public function webhookUrl(): string
    {
        $appUrl = $this->config->get('app.url', 'https://aykuttosun.org');
        $base = is_string($appUrl) && trim($appUrl) !== '' ? trim($appUrl) : 'https://aykuttosun.org';

        return rtrim($base, '/').'/zoom/webhook';
    }

    public function joinWindowMinutes(): int
    {
        if ($this->settings->has(ZoomSettings::JOIN_WINDOW_MINUTES)) {
            return ZoomJoinWindow::clampMinutes($this->settings->int(ZoomSettings::JOIN_WINDOW_MINUTES, ZoomJoinWindow::DEFAULT_MINUTES));
        }

        $raw = $this->config->get('services.zoom.join_window_minutes', ZoomJoinWindow::DEFAULT_MINUTES);

        return ZoomJoinWindow::clampMinutes(is_numeric($raw) ? (int) $raw : ZoomJoinWindow::DEFAULT_MINUTES);
    }

    public function oauthBaseUrl(): string
    {
        $raw = $this->config->get('services.zoom.oauth_base_url', 'https://zoom.us');

        return rtrim(is_string($raw) && trim($raw) !== '' ? trim($raw) : 'https://zoom.us', '/');
    }

    public function apiBaseUrl(): string
    {
        $raw = $this->config->get('services.zoom.api_base_url', 'https://api.zoom.us');

        return rtrim(is_string($raw) && trim($raw) !== '' ? trim($raw) : 'https://api.zoom.us', '/');
    }

    public function timeout(): int
    {
        $raw = $this->config->get('services.zoom.timeout', 10);

        return max(2, min(30, is_numeric($raw) ? (int) $raw : 10));
    }

    public function hasOAuthCredentials(): bool
    {
        return $this->accountId() !== '' && $this->clientId() !== '' && $this->clientSecret() !== '';
    }

    public function hasSdkCredentials(): bool
    {
        return $this->sdkClientId() !== '' && $this->sdkClientSecret() !== '';
    }

    public function isFullyConfigured(): bool
    {
        return $this->isEnabled() && $this->hasOAuthCredentials() && $this->hasSdkCredentials();
    }

    /**
     * Bir gizli alanın nereden geldiğini panel yardımı için söyler (gizli değer dönmez).
     *
     * @return 'db'|'env'|'none'
     */
    public function secretSource(string $settingKey, string $configKey): string
    {
        if (trim($this->settings->string($settingKey)) !== '') {
            return 'db';
        }

        $env = $this->config->get($configKey);

        return is_string($env) && trim($env) !== '' ? 'env' : 'none';
    }

    public function syntheticEmailKey(): string
    {
        $key = $this->config->get('app.key');

        if (! is_string($key) || trim($key) === '') {
            throw new \RuntimeException('Uygulama anahtarı (APP_KEY) tanımlı değil; sentetik Zoom e-postası üretilemez.');
        }

        return $key;
    }

    private function secretOrFallback(string $settingKey, string $configKey): string
    {
        $fromDb = trim($this->settings->string($settingKey));

        if ($fromDb !== '') {
            return $fromDb;
        }

        $fromEnv = $this->config->get($configKey);

        return is_string($fromEnv) ? trim($fromEnv) : '';
    }
}
