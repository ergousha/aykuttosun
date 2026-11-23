<?php

declare(strict_types=1);

namespace App\Foundation;

use Illuminate\Foundation\Application as BaseApplication;

/**
 * Hostinger dizin düzenini (TG §3.3) destekleyen uygulama sınıfı.
 *
 * Üretimde public_html'in bir üstündeki app-data/ dizini hem storage hem de
 * config/route/services/packages/events önbellek dosyalarının yeridir (TG-CFG-04).
 * Önbellek dizini verilmemişse Laravel'in varsayılanı (bootstrap/cache) kullanılır.
 */
class Application extends BaseApplication
{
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
            $this->useStoragePath($outside.'/app-data');
            $this->useCachePath($outside.'/app-data/bootstrap-cache');
        }

        return $this;
    }

    /**
     * Önbellek dosyalarının (config.php, routes-v7.php, services.php, packages.php, events.php)
     * yazılacağı dizini belirler. Dizin yoksa oluşturulur.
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

    /**
     * Ortam değişkeniyle (APP_CONFIG_CACHE vb.) açıkça verilen yol her zaman önceliklidir;
     * yoksa ve önbellek dizini tanımlıysa dosya o dizine yazılır.
     *
     * @param  string  $key
     * @param  string  $default
     * @return string
     */
    protected function normalizeCachePath($key, $default)
    {
        $path = parent::normalizeCachePath($key, $default);

        if ($this->cachePath === null || $path !== $this->bootstrapPath($default)) {
            return $path;
        }

        return $this->cachePath.'/'.basename($default);
    }
}
