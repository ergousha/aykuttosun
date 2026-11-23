<?php

declare(strict_types=1);

use Illuminate\Filesystem\Filesystem;

beforeEach(function (): void {
    $this->public = sys_get_temp_dir().'/public-'.bin2hex(random_bytes(6));
    mkdir($this->public);
    $this->app->usePublicPath($this->public);
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->public);
});

test('public/media dizini ve PHP\'yi kapatan .htaccess oluşturulur', function (): void {
    $this->artisan('app:prepare-directories')->assertSuccessful();

    $htaccess = $this->public.'/media/.htaccess';

    expect($htaccess)->toBeFile()
        ->and(file_get_contents($htaccess))->toBe(file_get_contents(resource_path('stubs/media.htaccess')))
        ->and(file_get_contents($htaccess))->toContain('Require all denied');
})->group('TG-ENV-08');

test('değiştirilmiş .htaccess şablondan yeniden yazılır', function (): void {
    mkdir($this->public.'/media');
    file_put_contents($this->public.'/media/.htaccess', '# bozuk');

    $this->artisan('app:prepare-directories')->assertSuccessful();

    expect(file_get_contents($this->public.'/media/.htaccess'))->toContain('Require all denied');
})->group('TG-ENV-08');
