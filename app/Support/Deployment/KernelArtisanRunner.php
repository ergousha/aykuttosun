<?php

declare(strict_types=1);

namespace App\Support\Deployment;

use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Support\Facades\Facade;
use Symfony\Component\Console\Output\BufferedOutput;

/**
 * Artisan::call karşılığı; komut çıktısını toplar ve komuttan sonra uygulama örneğini geri yükler.
 *
 * config:cache, yapılandırmayı okumak için bootstrap/app.php'yi aynı süreçte yeniden açar; bu yeni
 * Application örneği kendisini Container::getInstance() ve facade kökü yapar ve config:cache bunu geri
 * almaz (route:cache alır). Geri alınmazsa sonraki adımlar (up, PageCache) başka bir kapsayıcıda koşar.
 */
final readonly class KernelArtisanRunner implements ArtisanRunner
{
    public function __construct(
        private Kernel $kernel,
        private Application $app,
    ) {}

    public function call(string $command, array $parameters = []): ArtisanResult
    {
        $output = new BufferedOutput;

        try {
            $exitCode = $this->kernel->call($command, $parameters, $output);
        } finally {
            $this->restoreApplication();
        }

        return new ArtisanResult($exitCode, trim($output->fetch()));
    }

    private function restoreApplication(): void
    {
        if (Container::getInstance() !== $this->app) {
            Container::setInstance($this->app);
        }

        if (Facade::getFacadeApplication() !== $this->app) {
            Facade::clearResolvedInstances();
            Facade::setFacadeApplication($this->app);
        }
    }
}
