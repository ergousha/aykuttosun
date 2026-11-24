<?php

declare(strict_types=1);

namespace App\Providers;

use App\Domain\Media\FileInspector;
use App\Domain\Media\MediaLimits;
use App\Support\Media\ImageProcessor;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;

/**
 * Medya kütüphanesi servisleri (config/media.php). docs/kararlar.md K-B2-…
 */
final class MediaServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(function (Application $app): FileInspector {
            $config = $app->make('config')->get('media');

            return new FileInspector(MediaLimits::fromConfig(is_array($config) ? $config : []));
        });

        $this->app->singleton(ImageProcessor::class, static fn (): ImageProcessor => ImageProcessor::fromConfig());
    }
}
