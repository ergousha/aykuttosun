<?php

declare(strict_types=1);

namespace App\Support\Http;

use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Client\Factory as HttpFactory;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Bot doğrulaması: Cloudflare Turnstile (TG-APP-15 "bot doğrulama"; docs/kararlar.md K-D1-04).
 *
 * İki sürücü (config/services.php "turnstile.driver"):
 *   - "cloudflare": formda Turnstile parçacığı (challenges.cloudflare.com; CSP eki yalnızca form sayfasında,
 *     App\Http\Middleware\AllowBotChallenge), sunucuda siteverify isteği (Http facade → dış istek izin listesi).
 *     Yerelde Cloudflare'in her zaman geçen test anahtarları varsayılandır.
 *   - "fake": hiçbir dış istek yok (TG-TST-06). Formda gizli bir belirteç alanı olur; FAKE_FAILING_TOKEN dışındaki
 *     her dolu belirteç geçer. APP_ENV=testing'in varsayılanıdır; ÜRETİMDE YOK SAYILIR (her zaman cloudflare).
 *
 * Doğrulama kapalı kalırsa (servis yanıt vermez, gizli anahtar yok) talep reddedilir: botlara karşı güvenli taraf.
 */
final readonly class Turnstile
{
    public const string VERIFY_URL = 'https://challenges.cloudflare.com/turnstile/v0/siteverify';

    public const string SCRIPT_URL = 'https://challenges.cloudflare.com/turnstile/v0/api.js';

    /** Formun gönderdiği alan (Turnstile parçacığının adı). */
    public const string FIELD = 'cf-turnstile-response';

    /** Sahte sürücüde formun gizli alanına yazılan belirteç. */
    public const string FAKE_PASSING_TOKEN = 'senaryo-dogrulama-gecer';

    /** Sahte sürücüde doğrulamanın başarısız olduğunu sınamak için (senaryo: "bot doğrulaması başarısız"). */
    public const string FAKE_FAILING_TOKEN = 'senaryo-dogrulama-kalir';

    public const int TIMEOUT_SECONDS = 5;

    /** Turnstile belirteci en çok 2048 karakterdir. */
    public const int MAX_TOKEN_LENGTH = 2048;

    public function __construct(
        private Config $config,
        private HttpFactory $http,
        private Application $app,
        private LoggerInterface $log,
    ) {}

    public function usesFake(): bool
    {
        return $this->config->get('services.turnstile.driver') === 'fake' && ! $this->app->isProduction();
    }

    public function siteKey(): string
    {
        $key = $this->config->get('services.turnstile.site_key');

        return is_string($key) ? $key : '';
    }

    public function verify(?string $token, ?string $ip = null): bool
    {
        if ($token === null || $token === '' || strlen($token) > self::MAX_TOKEN_LENGTH) {
            return false;
        }

        if ($this->usesFake()) {
            return $token !== self::FAKE_FAILING_TOKEN;
        }

        $secret = $this->config->get('services.turnstile.secret_key');

        if (! is_string($secret) || $secret === '') {
            $this->log->warning('Turnstile gizli anahtarı tanımlı değil; katılım talebi doğrulanamadı.');

            return false;
        }

        try {
            $response = $this->http->asForm()
                ->timeout(self::TIMEOUT_SECONDS)
                ->post(self::VERIFY_URL, array_filter(['secret' => $secret, 'response' => $token, 'remoteip' => $ip]));
        } catch (Throwable $exception) {
            $this->log->warning('Turnstile doğrulama servisine ulaşılamadı.', ['error' => $exception::class]);

            return false;
        }

        if (! $response->successful()) {
            $this->log->warning('Turnstile doğrulama servisi hata döndürdü.', ['status' => $response->status()]);

            return false;
        }

        return $response->json('success') === true;
    }
}
