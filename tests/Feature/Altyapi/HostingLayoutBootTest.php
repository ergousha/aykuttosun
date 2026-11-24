<?php

declare(strict_types=1);

use App\Foundation\Application;
use Illuminate\Container\Container;
use Illuminate\Contracts\Console\Kernel as ConsoleKernel;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Facade;

/*
| TG-CFG-04: İlk deploy'da app-data/ boştur. Uygulama boş app-data ile açılabilmeli ve deploy sonrası
| komutlar (app:prepare-directories, config:cache, route:cache, event:cache) çalışabilmelidir.
*/

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/app-data-boot-'.bin2hex(random_bytes(6));
    mkdir($this->root.'/app-data', 0755, true);
    mkdir($this->root.'/public', 0755, true);
});

afterEach(function (): void {
    // Teste ait uygulamayı geri yükle: yeni uygulama Container ve Facade köklerini değiştirmişti.
    Container::setInstance($this->app);
    Facade::clearResolvedInstances();
    Facade::setFacadeApplication($this->app);

    (new Filesystem)->deleteDirectory($this->root);
});

test('boş app-data ile konsol çekirdeği açılır ve deploy komutları önbellekleri app-data\'ya yazar', function (): void {
    /** @var Application $app */
    $app = require base_path('bootstrap/app.php');
    $app->useAppDataPath($this->root.'/app-data');
    $app->usePublicPath($this->root.'/public');

    $kernel = $app->make(ConsoleKernel::class);
    $cache = $this->root.'/app-data/bootstrap-cache';

    expect($kernel->call('app:prepare-directories'))->toBe(0)
        ->and($kernel->call('config:cache'))->toBe(0)
        ->and($kernel->call('route:cache'))->toBe(0)
        ->and($kernel->call('event:cache'))->toBe(0)
        ->and($cache.'/config.php')->toBeFile()
        ->and($cache.'/routes-v7.php')->toBeFile()
        ->and($cache.'/events.php')->toBeFile()
        ->and($cache.'/packages.php')->not->toBeFile()
        ->and($cache.'/services.php')->toBeFile()
        ->and($this->root.'/app-data/framework/views')->toBeDirectory()
        ->and($this->root.'/public/media/.htaccess')->toBeFile()
        ->and(base_path('bootstrap/cache/config.php'))->not->toBeFile();
})->group('TG-CFG-04');

test('kalıcı app-data\'daki eski paket listesi okunmaz: kaldırılmış paketin sağlayıcısı açılışı bozmaz', function (): void {
    // Önceki bir sürümden kalan, artık kurulu olmayan bir paketin sağlayıcısını listeleyen manifest.
    mkdir($this->root.'/app-data/bootstrap-cache', 0755, true);
    file_put_contents(
        $this->root.'/app-data/bootstrap-cache/packages.php',
        "<?php return ['acme/kaldirildi' => ['providers' => ['Acme\\\\Removed\\\\RemovedServiceProvider']]];",
    );

    /** @var Application $app */
    $app = require base_path('bootstrap/app.php');
    $app->useAppDataPath($this->root.'/app-data');
    $app->usePublicPath($this->root.'/public');

    $kernel = $app->make(ConsoleKernel::class);

    expect($app->getCachedPackagesPath())->toBe(base_path('bootstrap/cache/packages.php'))
        ->and($kernel->call('list'))->toBe(0)
        ->and(array_keys($app->getLoadedProviders()))->not->toContain('Acme\\Removed\\RemovedServiceProvider');
})->group('TG-CFG-04', 'TG-TST-10');
