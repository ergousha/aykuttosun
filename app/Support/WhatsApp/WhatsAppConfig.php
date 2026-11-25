<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Domain\Settings\Settings;
use App\Domain\WhatsApp\RetryPolicy;
use App\Domain\WhatsApp\WhatsAppSettings;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;

/**
 * WhatsApp ayarlarının tek okuyucusu (docs/kararlar.md K-D2-02). Öncelik: panelde girilen ayar (settings tablosu;
 * erişim anahtarı, uygulama sırrı ve doğrulama anahtarı şifreli, TG-CFG-09) → ortam değişkeni yedeği
 * (config/services.php whatsapp, sunucudaki .env) → ortama göre varsayılan (grafik adresi: üretimde Meta, diğer
 * ortamlarda taklit; WhatsAppSettings::graphBaseUrlFor).
 *
 * Gizli değerler hiçbir zaman günlüğe veya panele açık yazılmaz; panel yalnızca masked() gösterir.
 */
final readonly class WhatsAppConfig
{
    public function __construct(
        private Settings $settings,
        private Config $config,
        private Application $app,
    ) {}

    /** Genel gönderim anahtarı (TG §12: varsayılan kapalı). */
    public function enabled(): bool
    {
        return $this->settings->bool(WhatsAppSettings::ENABLED);
    }

    public function phoneNumberId(): string
    {
        return $this->value(WhatsAppSettings::PHONE_NUMBER_ID, 'phone_number_id');
    }

    public function businessAccountId(): string
    {
        return $this->value(WhatsAppSettings::BUSINESS_ACCOUNT_ID, 'business_account_id');
    }

    public function accessToken(): string
    {
        return $this->value(WhatsAppSettings::ACCESS_TOKEN, 'access_token');
    }

    public function appSecret(): string
    {
        return $this->value(WhatsAppSettings::APP_SECRET, 'app_secret');
    }

    public function webhookVerifyToken(): string
    {
        return $this->value(WhatsAppSettings::WEBHOOK_VERIFY_TOKEN, 'webhook_verify_token');
    }

    public function apiVersion(): string
    {
        $version = $this->settings->string(WhatsAppSettings::API_VERSION);

        return preg_match('/^v\d{1,3}\.\d{1,3}$/', $version) === 1 ? $version : (string) WhatsAppSettings::DEFAULTS[WhatsAppSettings::API_VERSION];
    }

    public function graphBaseUrl(): string
    {
        $url = $this->value(WhatsAppSettings::GRAPH_BASE_URL, 'graph_base_url');

        return rtrim($url !== '' ? $url : WhatsAppSettings::graphBaseUrlFor((string) $this->app->environment()), '/');
    }

    public function templateLanguage(): string
    {
        $language = $this->settings->string(WhatsAppSettings::TEMPLATE_LANGUAGE);

        return $language !== '' ? $language : (string) WhatsAppSettings::DEFAULTS[WhatsAppSettings::TEMPLATE_LANGUAGE];
    }

    public function ratePerMinute(): int
    {
        return max(1, $this->settings->int(WhatsAppSettings::RATE_PER_MINUTE, 60));
    }

    public function retryPolicy(): RetryPolicy
    {
        $schedule = [];

        foreach ($this->settings->array(WhatsAppSettings::BACKOFF_SECONDS, [60, 300, 900, 3600]) as $seconds) {
            if (is_numeric($seconds)) {
                $schedule[] = (int) $seconds;
            }
        }

        return new RetryPolicy(max(1, $this->settings->int(WhatsAppSettings::MAX_ATTEMPTS, 5)), $schedule);
    }

    public function defaultSendOffsetMinutes(): int
    {
        return max(0, $this->settings->int(WhatsAppSettings::DEFAULT_SEND_OFFSET_MINUTES, 60));
    }

    /**
     * Gönderim için eksik ayarların Türkçe adları (boşsa gönderime hazır).
     *
     * @return list<string>
     */
    public function missing(): array
    {
        $missing = [];

        if ($this->phoneNumberId() === '') {
            $missing[] = 'Telefon numarası kimliği';
        }

        if ($this->accessToken() === '') {
            $missing[] = 'Erişim anahtarı';
        }

        return $missing;
    }

    public function isConfigured(): bool
    {
        return $this->missing() === [];
    }

    /**
     * Gönderim açık ve ayarlar tam mı? Değilse Türkçe neden.
     */
    public function sendingBlockedReason(): ?string
    {
        if (! $this->enabled()) {
            return 'WhatsApp gönderimi ayarlardan kapalı (Site › WhatsApp Ayarları).';
        }

        if (! $this->isConfigured()) {
            return 'WhatsApp ayarları eksik: '.implode(', ', $this->missing()).'.';
        }

        return null;
    }

    /**
     * Gizli değerin panel gösterimi: yalnızca son 4 karakter ("••••••••1234"); boşsa null.
     */
    public static function masked(string $secret): ?string
    {
        if ($secret === '') {
            return null;
        }

        return str_repeat('•', 8).(mb_strlen($secret) > 8 ? mb_substr($secret, -4) : '');
    }

    /**
     * Değer panelden mi (ayar), ortamdan mı geliyor? Panelde kaynağı göstermek için.
     */
    public function source(string $settingKey, string $configKey): ?string
    {
        if ($this->settings->string($settingKey) !== '') {
            return 'panel';
        }

        return $this->envValue($configKey) !== '' ? 'env' : null;
    }

    private function value(string $settingKey, string $configKey): string
    {
        $value = trim($this->settings->string($settingKey));

        return $value !== '' ? $value : $this->envValue($configKey);
    }

    private function envValue(string $configKey): string
    {
        $value = $this->config->get('services.whatsapp.'.$configKey);

        return is_scalar($value) ? trim((string) $value) : '';
    }
}
