<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Security\LockoutSchedule;
use App\Models\BlockedEmail;
use App\Models\Member;
use App\Models\User;
use App\Support\Auth\AuthenticationAuditor;
use App\Support\Auth\LoginThrottle;
use App\Support\Auth\SessionTerminator;
use App\Support\Csp\ContentSecurityPolicy;
use App\Support\Http\OutboundAllowlist;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Contracts\Validation\UncompromisedVerifier;
use Illuminate\Http\Client\Factory as HttpFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\NotPwnedVerifier;
use Illuminate\Validation\Rules\Password;

/**
 * Kimlik ve güvenlik (Dalga B1): CSP, adlandırılmış hız sınırları, parola kuralları, dış HTTP izin listesi,
 * giriş/çıkış denetim kaydı ve oturum sonlandırma. Kararlar: docs/kararlar.md K-B1-….
 */
class SecurityServiceProvider extends ServiceProvider
{
    /**
     * Adlandırılmış hız sınırlayıcılar (TG-SEC-10): IP başına dakikalık deneme sayısı. "katilim" (başvuru
     * formu) ve "arama" Dalga D'de rotaya `StrictThrottle::class.':katilim'` / `':arama'` ile bağlanır (K-DD-01).
     *
     * @var array<string, int>
     */
    public const array RATE_LIMITS = [
        'login' => 10,
        'password-reset' => 5,
        'katilim' => 5,
        'arama' => 30,
        // Sesli dinleme sayacı (GET /i/dinle/{tür}/{id}, K-C0-03).
        'dinle' => 60,
        // Söz beğeni sayacı (POST /i/begen/soz/{id}, K-ED-11).
        'begeni' => 60,
        // Site üyeliği uç noktaları (#64).
        'member-register' => 5,
        'member-login' => 10,
        'member-mfa' => 10,
        'member-verification' => 6,
        'member-password-reset' => 5,
        // Site içi Zoom oda oturumu başlatma (POST /etkinlikler/tevhidhane/{slug}/katil/oturum, #66).
        'zoom-session' => 10,
        // Zoom Webhook bildirimleri (POST /zoom/webhook, #67): Zoom ortak çıkış IP'lerinden gelen yoğun oturum başlangıcı trafiği için yüksek eşik.
        'zoom-webhook' => 3000,
    ];

    /** Parola sızıntı servisi (api.pwnedpasswords.com) için en uzun bekleme, saniye. */
    public const int PWNED_TIMEOUT = 5;

    public function register(): void
    {
        $this->app->singleton(function (Application $app): ContentSecurityPolicy {
            $config = $app->make(Config::class);

            /** @var array<string, list<string>> $site */
            $site = $config->get('security.csp.site', []);
            /** @var array<string, list<string>> $panel */
            $panel = $config->get('security.csp.panel', []);

            return new ContentSecurityPolicy($site, $panel, $this->devServerOrigins($app));
        });

        $this->app->singleton(function (Application $app): LoginThrottle {
            $config = $app->make(Config::class);

            /** @var list<int> $minutes */
            $minutes = $config->get('security.login_throttle.lockout_minutes', [1, 5, 15, 60]);
            $key = $config->get('app.key');

            return new LoginThrottle(
                $app->make('db')->connection(),
                new LockoutSchedule((int) $config->get('security.login_throttle.threshold', 5), $minutes),
                is_string($key) ? $key : '',
                (int) $config->get('security.login_throttle.reset_after', 86_400),
            );
        });

        // Sızıntı denetimi kısa zaman aşımıyla; servis erişilemezse parola kabul edilir ve hata günlüğe
        // yazılır (Laravel NotPwnedVerifier davranışı, K-B1-02).
        $this->app->singleton(UncompromisedVerifier::class, fn (Application $app): NotPwnedVerifier => new NotPwnedVerifier(
            $app->make(HttpFactory::class),
            self::PWNED_TIMEOUT,
        ));
    }

    public function boot(Config $config): void
    {
        // Üretimde hata ayıklama modu hiçbir koşulda açılmaz: hata sayfaları yığın izi, dosya yolu veya sürüm
        // göstermez (TG-SEC-18). Açılışta APP_DEBUG=true idiyse /health (TG-CFG-05) bunu 500 ile bildirir.
        $config->set('security.debug_enabled', $config->get('app.debug') === true);

        if ($this->app->isProduction()) {
            $config->set('app.debug', false);
        }

        if ($config->get('security.force_https') === true) {
            URL::forceScheme('https');
        }

        // TG-SEC-01: en az 12 karakter, bilinen sızıntılardaki parolalar reddedilir. Filament profil ve parola
        // sıfırlama sayfaları ile kullanıcı formu Password::default() kullanır.
        Password::defaults(static fn (): Password => Password::min(12)->max(255)->uncompromised());

        foreach (self::RATE_LIMITS as $name => $perMinute) {
            RateLimiter::for($name, static function (Request $request) use ($name, $perMinute): Limit {
                if ($name === 'zoom-session') {
                    $memberId = $request->user('member')?->getAuthIdentifier();
                    $key = $memberId !== null ? 'member:'.(is_scalar($memberId) ? (string) $memberId : '') : (string) $request->ip();

                    return Limit::perMinute($perMinute)->by($key);
                }

                return Limit::perMinute($perMinute)->by((string) $request->ip());
            });
        }

        // TG-SEC-16: Http facade'ıyla yapılan her giden istek izin listesinden geçer.
        /** @var list<string> $allowlist */
        $allowlist = $config->get('services.outbound_allowlist', []);
        Http::globalMiddleware(new OutboundAllowlist($allowlist));

        Event::subscribe(AuthenticationAuditor::class);

        // TG-SEC-03/04: parola değişince (sıfırlama dahil) veya hesap devre dışı kalınca açık oturumlar kapanır.
        User::updated(function (User $user): void {
            $passwordChanged = $user->wasChanged('password');
            $deactivated = $user->wasChanged('is_active') && ! $user->is_active;

            if (! $passwordChanged && ! $deactivated) {
                return;
            }

            $this->app->make(SessionTerminator::class)->terminate($user, $this->currentSessionOf($user));
        });

        // #64: üye parolası değişince, hesap pasifleştirilince, engellenince veya anonimleştirilince oturumları kapanır.
        Member::updated(function (Member $member): void {
            $passwordChanged = $member->wasChanged('password');
            $deactivated = $member->wasChanged('is_active') && ! $member->is_active;
            $blocked = $member->wasChanged('blocked_at') && $member->blocked_at !== null;
            $anonymized = $member->wasChanged('anonymized_at') && $member->anonymized_at !== null;

            if (! $passwordChanged && ! $deactivated && ! $blocked && ! $anonymized) {
                return;
            }

            $except = $passwordChanged && ! $deactivated && ! $blocked && ! $anonymized
                ? $this->currentMemberSessionOf($member)
                : null;

            $this->app->make(SessionTerminator::class)->terminateMember($member, $except);
        });

        BlockedEmail::created(function (BlockedEmail $blocked): void {
            $member = Member::query()->where('email', $blocked->email)->first();

            if ($member instanceof Member) {
                $this->app->make(SessionTerminator::class)->terminateMember($member);
            }
        });
    }

    /**
     * İşlemi kullanıcının kendisi yapıyorsa (profilden parola değişikliği) o anki oturumu korunur.
     */
    private function currentSessionOf(User $user): ?string
    {
        $request = $this->app->make('request');
        $actor = $this->app->make(AuthFactory::class)->guard()->user();

        if (! $request instanceof Request || ! $request->hasSession() || ! $actor instanceof User || ! $actor->is($user)) {
            return null;
        }

        return $request->session()->getId();
    }

    private function currentMemberSessionOf(Member $member): ?string
    {
        $request = $this->app->make('request');
        $actor = $this->app->make(AuthFactory::class)->guard('member')->user();

        if (! $request instanceof Request || ! $request->hasSession() || ! $actor instanceof Member || ! $actor->is($member)) {
            return null;
        }

        return $request->session()->getId();
    }

    /**
     * Vite geliştirme sunucusu çalışıyorsa (public/hot) adresi CSP'ye eklenir; yalnızca local ortam.
     *
     * @return list<string>
     */
    private function devServerOrigins(Application $app): array
    {
        $hot = $app->publicPath('hot');

        if (! $app->environment('local') || ! is_file($hot)) {
            return [];
        }

        $parts = parse_url(trim((string) file_get_contents($hot)));

        if (! is_array($parts) || ! isset($parts['scheme'], $parts['host'])) {
            return [];
        }

        return [$parts['scheme'].'://'.$parts['host'].(isset($parts['port']) ? ':'.$parts['port'] : '')];
    }
}
