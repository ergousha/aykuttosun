<?php

declare(strict_types=1);

use App\Foundation\Application;
use Illuminate\Container\Container;
use Illuminate\Filesystem\Filesystem;

/*
| TG-CFG-02 / TG-CFG-04: Üretimde .env ve app-data/ public_html'in bir üstündedir.
*/

beforeEach(function (): void {
    $this->root = sys_get_temp_dir().'/hosting-layout-'.bin2hex(random_bytes(6));
    $this->base = $this->root.'/public_html';
    mkdir($this->base, 0755, true);
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->root);
    Container::setInstance();
});

test('üst dizinde .env ve app-data yoksa Laravel varsayılanları kullanılır', function (): void {
    $app = new Application($this->base)->useHostingLayout();

    expect($app->environmentPath())->toBe($this->base)
        ->and($app->storagePath())->toBe($this->base.'/storage')
        ->and($app->getCachedConfigPath())->toBe($this->base.'/bootstrap/cache/config.php');
})->group('TG-CFG-02', 'TG-CFG-04');

test('üst dizindeki .env kullanılır', function (): void {
    touch($this->root.'/.env');

    $app = new Application($this->base)->useHostingLayout();

    expect($app->environmentPath())->toBe($this->root);
})->group('TG-CFG-02');

test('uygulama kökünde .env varsa üst dizindeki .env yok sayılır', function (): void {
    touch($this->root.'/.env');
    touch($this->base.'/.env');

    $app = new Application($this->base)->useHostingLayout();

    expect($app->environmentPath())->toBe($this->base);
})->group('TG-CFG-02');

test('app-data varsa storage ve önbellek dosyaları oraya yazılır', function (): void {
    mkdir($this->root.'/app-data');

    $app = new Application($this->base)->useHostingLayout();
    $cache = $this->root.'/app-data/bootstrap-cache';

    expect($app->storagePath())->toBe($this->root.'/app-data')
        ->and($app->storagePath('logs'))->toBe($this->root.'/app-data/logs')
        ->and(is_dir($cache))->toBeTrue()
        ->and($app->getCachedConfigPath())->toBe($cache.'/config.php')
        ->and($app->getCachedRoutesPath())->toBe($cache.'/routes-v7.php')
        ->and($app->getCachedServicesPath())->toBe($cache.'/services.php')
        // Paket listesi sürümle gelir; kalıcı app-data'daki eski bir kopya okunmaz (K-BD-10).
        ->and($app->getCachedPackagesPath())->toBe($this->base.'/bootstrap/cache/packages.php')
        ->and($app->getCachedEventsPath())->toBe($cache.'/events.php');
})->group('TG-CFG-04');

test('boş app-data\'da açılış için gereken storage iskeleti oluşturulur', function (): void {
    mkdir($this->root.'/app-data');

    new Application($this->base)->useHostingLayout();

    foreach (['app/private', 'framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'bootstrap-cache'] as $directory) {
        expect($this->root.'/app-data/'.$directory)->toBeDirectory();
    }

    expect($this->base.'/storage')->not->toBeDirectory();
})->group('TG-CFG-04');
