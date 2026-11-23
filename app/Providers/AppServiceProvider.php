<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\ServiceProvider;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\ImageManagerInterface;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(function (Application $app): ImageManager {
            $config = $app->make('config');

            $driver = $config->get('image.driver') === 'imagick' && extension_loaded('imagick')
                ? new ImagickDriver
                : new GdDriver;

            /** @var array<string, bool> $options */
            $options = $config->get('image.options', []);

            return new ImageManager($driver, ...$options);
        });

        $this->app->alias(ImageManager::class, ImageManagerInterface::class);
    }

    public function boot(): void
    {
        //
    }
}
