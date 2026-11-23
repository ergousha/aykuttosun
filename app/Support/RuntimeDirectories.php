<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Filesystem\Filesystem;

/**
 * Çalışma zamanında gereken, Git'te izlenmeyen dizinleri hazırlar.
 *
 * - storage (üretimde app-data/) alt dizinleri
 * - public/media ve PHP'yi kapatan public/media/.htaccess (TG-ENV-08)
 *
 * public/media altında depoda izlenen dosya bulunmaz (TG-CI-09); bu yüzden .htaccess
 * resources/stubs/media.htaccess şablonundan her çalıştırmada yeniden yazılır.
 */
final readonly class RuntimeDirectories
{
    public const string MEDIA_HTACCESS_STUB = 'stubs/media.htaccess';

    public function __construct(
        private Application $app,
        private Filesystem $files,
    ) {}

    /**
     * @return list<string>
     */
    public function storageDirectories(): array
    {
        return [
            $this->app->storagePath('app/private'),
            $this->app->storagePath('backups'),
            $this->app->storagePath('framework/cache/data'),
            $this->app->storagePath('framework/sessions'),
            $this->app->storagePath('framework/testing'),
            $this->app->storagePath('framework/views'),
            $this->app->storagePath('logs'),
        ];
    }

    public function mediaDirectory(): string
    {
        return $this->app->publicPath('media');
    }

    /**
     * Eksik dizinleri oluşturur ve medya .htaccess dosyasını yazar.
     *
     * @return list<string> oluşturulan veya güncellenen yollar
     */
    public function prepare(): array
    {
        $touched = [];

        foreach ([...$this->storageDirectories(), $this->mediaDirectory()] as $directory) {
            if (! $this->files->isDirectory($directory)) {
                $this->files->makeDirectory($directory, 0755, true);
                $touched[] = $directory;
            }
        }

        $htaccess = $this->mediaDirectory().'/.htaccess';
        $contents = $this->files->get($this->app->resourcePath(self::MEDIA_HTACCESS_STUB));

        if (! $this->files->exists($htaccess) || $this->files->get($htaccess) !== $contents) {
            $this->files->put($htaccess, $contents);
            $touched[] = $htaccess;
        }

        return $touched;
    }
}
