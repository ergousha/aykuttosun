<?php

declare(strict_types=1);

use App\Support\Deployment\PostDeploy;
use App\Support\Deployment\ReleaseState;
use Illuminate\Container\Container;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Facade;

/*
| Deploy sonrası adımların GERÇEK Artisan komutlarıyla, aynı süreçte (disable_functions etkin: exec ve
| proc_open kapalı) çalıştığının uçtan uca denemesi (TG-ENV-10, TG-ARC-01). Storage ve önbellek dosyaları
| geçici bir dizine yönlendirilir; çalışma kopyasındaki bootstrap/cache ve storage değişmez.
*/

beforeEach(function (): void {
    $this->sandbox = sys_get_temp_dir().'/post-deploy-it-'.bin2hex(random_bytes(6));

    foreach (['framework/cache/data', 'framework/sessions', 'framework/views', 'logs', 'app/private', 'bootstrap-cache'] as $directory) {
        mkdir($this->sandbox.'/'.$directory, 0755, true);
    }

    $this->app->useStoragePath($this->sandbox);
    $this->app->useCachePath($this->sandbox.'/bootstrap-cache');
    config(['app.maintenance.driver' => 'file']);

    $this->app->instance(ReleaseState::class, new ReleaseState(
        $this->app,
        new Filesystem,
        $this->sandbox.'/RELEASE',
        $this->sandbox.'/app/private/deploy/release-state.json',
    ));
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->sandbox);
});

test('gerçek komutlarla: bakım modu, migrate, config/route/view önbelleği ve bakım modundan çıkış', function (): void {
    file_put_contents($this->sandbox.'/RELEASE', '0123456789abcdef0123456789abcdef01234567');
    $app = $this->app;

    $result = app(PostDeploy::class)->run();

    expect($result->status)->toBe('applied', $result->message)
        ->and(is_file($this->sandbox.'/bootstrap-cache/config.php'))->toBeTrue()
        ->and(glob($this->sandbox.'/bootstrap-cache/routes-*.php'))->not->toBeEmpty()
        ->and(is_file($this->sandbox.'/framework/down'))->toBeFalse()
        ->and(is_file($this->sandbox.'/framework/maintenance.php'))->toBeFalse()
        ->and($app->isDownForMaintenance())->toBeFalse()
        // config:cache uygulamayı aynı süreçte yeniden açar; kapsayıcı ve facade kökü geri yüklenmiş olmalı.
        ->and(Container::getInstance())->toBe($app)
        ->and(Facade::getFacadeApplication())->toBe($app)
        ->and(app(ReleaseState::class)->read()['applied'])->toBe('0123456789abcdef0123456789abcdef01234567');

    $cached = require $this->sandbox.'/bootstrap-cache/config.php';
    expect($cached['app']['name'] ?? null)->toBe(config('app.name'));
})->group('TG-ENV-10', 'TG-ARC-01');
