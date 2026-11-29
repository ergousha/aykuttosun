<?php

declare(strict_types=1);

namespace App\Foundation;

use Illuminate\Foundation\Application as BaseApplication;
use Override;

/**
 * Hostinger dizin düzenini (TG §3.3) destekleyen uygulama sınıfı.
 *
 * Üretimde public_html'in bir üstündeki app-data/ dizini hem storage hem de
 * config/route/services/events önbellek dosyalarının yeridir (TG-CFG-04).
 * Önbellek dizini verilmemişse Laravel'in varsayılanı (bootstrap/cache) kullanılır.
 *
 * İstisna: paket listesi (packages.php) sürümle birlikte bootstrap/cache'te kalır (K-BD-10). Laravel bu dosyayı
 * yalnızca yoksa yeniden üretir; deploy'lar arasında kalıcı app-data'da dursaydı kaldırılan bir paketin sağlayıcısı
 * uygulamayı (ve deploy sonrası adımları çalıştıracak schedule:run'ı) açılmaz hale getirir, eklenen paketin
 * sağlayıcısı ise hiç kaydedilmezdi. Paket, composer --no-dev'in ürettiği taze dosyayı taşır.
 */
class Application extends BaseApplication
{
    /** Uygulamanın açılabilmesi için app-data altında bulunması gereken dizinler. */
    public const array APP_DATA_SKELETON = [
        'app/private',
        'framework/cache/data',
        'framework/sessions',
        'framework/views',
        'logs',
    ];

    /**
     * Uygulama ad alanı sabitlenir: üretim paketinde composer.json bulunmaz (Hostinger Git
     * composer.json görünce proc_open gerektiren composer install tetikler), bu yüzden
     * Application::getNamespace() dosyayı okumadan doğrudan döner.
     *
     * @var string
     */
    #[Override]
    protected $namespace = 'App\\';

    protected ?string $cachePath = null;

    /**
     * Hostinger dizin düzenini uygular (TG-CFG-02, TG-CFG-04):
     *
     *   domains/aykuttosun.org/
     *   ├── .env          gizli bilgiler
     *   ├── app-data/     storage + config/route/... önbellek dosyaları
     *   └── public_html/  uygulama kökü (base_path)
     *
     * Uygulama kökünde kendi .env dosyası varsa (yerel geliştirme, worktree) o kullanılır; böylece
     * üst dizinde tesadüfen duran bir .env yerel ortama karışmaz. Üretimde public_html'de .env yoktur.
     * env() çağrılmaz (TG-CFG-03); yalnızca dosya ve dizin varlığına bakılır.
     */
    public function useHostingLayout(): static
    {
        $outside = dirname($this->basePath());

        if (! is_file($this->basePath('.env')) && is_file($outside.'/.env')) {
            $this->useEnvironmentPath($outside);
        }

        if (is_dir($outside.'/app-data')) {
            $this->useAppDataPath($outside.'/app-data');
        }

        return $this;
    }

    /**
     * Storage'ı ve önbellek dosyalarını verilen app-data dizinine taşır.
     *
     * İlk deploy'da app-data boştur; servis sağlayıcılar açılışta storage alt dizinlerine yazar
     * (ör. view.compiled = realpath(storage/framework/views), yoksa her artisan komutu düşer). Bu yüzden
     * en küçük iskelet burada oluşturulur. Yalnızca mkdir kullanılır (TG-ARC-01); geri kalan dizinleri
     * `app:prepare-directories` hazırlar.
     */
    public function useAppDataPath(string $path): static
    {
        $path = rtrim($path, '/');

        foreach (self::APP_DATA_SKELETON as $directory) {
            if (! is_dir($path.'/'.$directory)) {
                mkdir($path.'/'.$directory, 0755, true);
            }
        }

        $this->useStoragePath($path);
        $this->useCachePath($path.'/bootstrap-cache');

        return $this;
    }

    /**
     * Önbellek dosyalarının (config.php, routes-v7.php, services.php, events.php) yazılacağı dizini belirler. Dizin yoksa oluşturulur.
     */
    public function useCachePath(string $path): static
    {
        $path = rtrim($path, '/');

        if (! is_dir($path)) {
            mkdir($path, 0755, true);
        }

        $this->cachePath = $path;

        return $this;
    }

    public function cachePath(): ?string
    {
        return $this->cachePath;
    }

    /** Sürümle birlikte gelen, app-data'ya taşınmayan önbellek dosyaları (bkz. sınıf açıklaması). */
    public const array RELEASE_CACHE_FILES = ['cache/packages.php'];

    /**
     * Ortam değişkeniyle (APP_CONFIG_CACHE vb.) açıkça verilen yol her zaman önceliklidir;
     * yoksa ve önbellek dizini tanımlıysa dosya o dizine yazılır. Sürüm dosyaları (packages.php) bootstrap/cache'te
     * kalır.
     *
     * @param  string  $key
     * @param  string  $default
     * @return string
     */
    protected function normalizeCachePath($key, $default)
    {
        $path = parent::normalizeCachePath($key, $default);

        if ($this->cachePath === null || $path !== $this->bootstrapPath($default) || in_array($default, self::RELEASE_CACHE_FILES, true)) {
            return $path;
        }

        return $this->cachePath.'/'.basename($default);
    }
}
