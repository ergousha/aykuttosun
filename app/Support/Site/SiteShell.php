<?php

declare(strict_types=1);

namespace App\Support\Site;

use App\Domain\Settings\Settings;
use App\Domain\Site\MenuLocation;
use App\Domain\Site\ThemePreference;
use App\Models\ContactChannel;
use Closure;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use PDOException;

/**
 * Ziyaretçi sitesi kabuğunun (Blade düzeni) verisi: site ayarları, menüler, sayfa altı kanalları, mutlak
 * adresler. Düzende: @inject('shell', \App\Support\Site\SiteShell::class); her çizimde yeni bir örnek alınır
 * (kapsayıcıda tekil değildir), menüler ve kanallar o örnekte bir kez yüklenir.
 *
 * Veritabanına erişilemezse (bakım modu, hata sayfası) varsayılanlarla çalışır; hata sayfaları bu yüzden
 * hiçbir koşulda ikinci bir hataya yol açmaz.
 */
final class SiteShell
{
    public const string SITE_NAME = 'site.name';

    public const string MOTTO = 'site.motto';

    public const string DESCRIPTION = 'site.description';

    public const string DEFAULT_THEME = 'site.default_theme';

    public const string MOTTO_SIGNATURE = 'footer.motto_signature';

    public const string COPYRIGHT = 'footer.copyright';

    public const string FOOTER_NOTE = 'footer.note';

    public const string LOGO_HEADER = 'brand.logo_header';

    public const string OG_IMAGE = 'brand.og_image';

    public const string APP_ICON = 'brand.app_icon';

    public const string PARTNER_LOGO = 'brand.partner_logo';

    public const string APP_DESCRIPTION = 'pwa.description';

    /** Ayar yoksa (veya veritabanı yoksa) kullanılan değerler: eski sitenin metinleri ve marka dosyaları. */
    public const array DEFAULTS = [
        self::SITE_NAME => 'Aykut Tosun',
        self::MOTTO => 'İlim, kendinden var olana değil, kendini var edene götürür.',
        self::DESCRIPTION => 'Aykut Tosun’un Mesnevî-i Şerîf ve İrfan sohbetleri, İrfan Risaleleri, makaleler, denemeler, şiirler ve hikmetli sözler.',
        self::DEFAULT_THEME => 'system',
        self::MOTTO_SIGNATURE => 'Aykut Tosun',
        self::COPYRIGHT => 'Bu sitedeki tüm içerikler (yazılar, görseller, videolar, ses kayıtları) eser sahibinin izni olmaksızın kopyalanamaz, çoğaltılamaz, yayımlanamaz. 5846 sayılı FSEK kapsamında tüm hakları saklıdır.',
        self::FOOTER_NOTE => '',
        self::LOGO_HEADER => '/brand/svg/aykut-tosun-yatay-altin-krem.svg',
        self::OG_IMAGE => '/icons/og-image.png',
        self::APP_ICON => '/icons/icon-192.png',
        self::PARTNER_LOGO => '/icons/tefekkur-denizi-yatay.png',
        self::APP_DESCRIPTION => 'Aykut Tosun rehberliğinde sohbetler, makaleler, denemeler, şiirler ve sözler.',
    ];

    /** Varsayılan logonun boyutları (CLS olmasın diye img width/height). */
    public const array DEFAULT_LOGO_SIZE = [1173, 280];

    public const string THEME_COLOR = '#0b2338';

    private bool $databaseAvailable = true;

    /** @var array<string, list<NavItem>> */
    private array $menus = [];

    /** @var list<ContactChannel>|null */
    private ?array $footerChannels = null;

    public function __construct(
        private readonly Settings $settings,
        private readonly SiteNavigation $navigation,
        private readonly Request $request,
        private readonly Config $config,
    ) {}

    /**
     * Veritabanına hiç dokunmayan kabuk (500 ve 503 hata sayfaları).
     */
    public function withoutDatabase(): self
    {
        $this->databaseAvailable = false;

        return $this;
    }

    public function setting(string $key): string
    {
        $default = self::DEFAULTS[$key] ?? '';

        if (! $this->databaseAvailable) {
            return $default;
        }

        $value = $this->guard(fn (): mixed => $this->settings->get($key), null);

        return is_scalar($value) && (string) $value !== '' ? (string) $value : $default;
    }

    /**
     * Boş bırakılabilen metin ayarı (ör. footer.note): kayıt varsa boş değer de geçerlidir.
     */
    public function optionalSetting(string $key): string
    {
        if (! $this->databaseAvailable) {
            return self::DEFAULTS[$key] ?? '';
        }

        $value = $this->guard(fn (): mixed => $this->settings->get($key, self::DEFAULTS[$key] ?? ''), '');

        return is_scalar($value) ? (string) $value : '';
    }

    public function siteName(): string
    {
        return $this->setting(self::SITE_NAME);
    }

    public function defaultTheme(): ThemePreference
    {
        return ThemePreference::tryFrom($this->setting(self::DEFAULT_THEME)) ?? ThemePreference::System;
    }

    public function logoUrl(): string
    {
        return $this->setting(self::LOGO_HEADER);
    }

    /**
     * @return array{0: int, 1: int}|null varsayılan logo için boyutlar; başka logo seçildiyse null
     */
    public function logoSize(): ?array
    {
        return $this->logoUrl() === self::DEFAULTS[self::LOGO_HEADER] ? self::DEFAULT_LOGO_SIZE : null;
    }

    /**
     * @return list<NavItem>
     */
    public function menu(MenuLocation $location): array
    {
        if (! $this->databaseAvailable) {
            return [];
        }

        return $this->menus[$location->value] ??= $this->guard(
            fn (): array => $this->navigation->items($location, $this->currentPath()),
            [],
        );
    }

    /**
     * Sayfa altında gösterilecek iletişim kanalları (show_in_footer).
     *
     * @return list<ContactChannel>
     */
    public function footerChannels(): array
    {
        if (! $this->databaseAvailable) {
            return [];
        }

        return $this->footerChannels ??= $this->guard(
            fn (): array => array_values(ContactChannel::query()->active()->where('show_in_footer', true)->ordered()->get()
                ->filter(static fn (ContactChannel $channel): bool => LinkUrl::isSafe($channel->href()))
                ->all()),
            [],
        );
    }

    public function currentPath(): string
    {
        return LinkUrl::normalizePath('/'.ltrim($this->request->getPathInfo(), '/'));
    }

    /**
     * Sitenin kök adresi (config app.url), sonunda eğik çizgi olmadan.
     */
    public function baseUrl(): string
    {
        $url = $this->config->get('app.url');

        return rtrim(is_string($url) && $url !== '' ? $url : $this->request->getSchemeAndHttpHost(), '/');
    }

    /**
     * Site içi yolu veya adresi mutlak adrese çevirir (canonical, og:image, JSON-LD).
     */
    public function absoluteUrl(string $pathOrUrl): string
    {
        if (preg_match('#^https?://#i', $pathOrUrl) === 1) {
            return $pathOrUrl;
        }

        return $this->baseUrl().'/'.ltrim($pathOrUrl, '/');
    }

    public function canonicalUrl(?string $path = null): string
    {
        $path = LinkUrl::normalizePath($path ?? $this->currentPath());

        return $path === '/' ? $this->baseUrl().'/' : $this->baseUrl().$path;
    }

    /**
     * @template T
     *
     * @param  Closure(): T  $callback
     * @param  T  $fallback
     * @return T
     */
    private function guard(Closure $callback, mixed $fallback): mixed
    {
        try {
            return $callback();
        } catch (QueryException|PDOException $exception) {
            $this->databaseAvailable = false;
            Log::warning('Site kabuğu veritabanına erişemedi; varsayılanlar kullanılıyor.', ['error' => $exception->getMessage()]);

            return $fallback;
        }
    }
}
