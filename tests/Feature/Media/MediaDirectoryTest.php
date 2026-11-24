<?php

declare(strict_types=1);

/*
| TG-ENV-08 ve TG-APP-21 (medya diski): public/media altındaki dosyalar Apache tarafından statik sunulur.
| PHP çalıştırılmaz; HTTP Range istekleri 206 ile yanıtlanır (Laravel bunun için kod içermez).
|
| Gerçek Apache denetimi (.php çalışmaz, Range → 206): tests/Canli/MediaApacheTest.php; bin/senaryo onu geçici
| uygulama konteynerinde her koşumda çalıştırır (K-BD-05). Kurallar burada şablon testleriyle denetlenir.
*/

test('medya diski public/media köküne ve /media adresine bağlıdır (statik sunum)', function (): void {
    expect(config('filesystems.disks.media.root'))->toBe(public_path('media'))
        ->and(config('filesystems.disks.media.url'))->toBe('/media')
        ->and(config('filesystems.links'))->toBe([])
        ->and(collect(app('router')->getRoutes()->getRoutes())->map->uri()->filter(fn (string $uri): bool => str_starts_with($uri, 'media')))->toBeEmpty();
})->group('TG-ENV-08', 'TG-APP-21');

test('medya .htaccess şablonu PHP\'yi kapatır, yalnızca medya uzantılarını sunar', function (): void {
    $htaccess = (string) file_get_contents(resource_path('stubs/media.htaccess'));

    expect($htaccess)
        ->toContain('php_flag engine off')
        ->toContain('RemoveHandler .php')
        ->toContain("<FilesMatch \".\">\n    Require all denied")
        ->toContain('<FilesMatch "(?i)^[^.]+\.(jpe?g|png|webp|avif|pdf|mp3|m4a)$">')
        ->toContain('Options -Indexes -ExecCGI')
        ->toContain('X-Content-Type-Options "nosniff"')
        ->toContain('AddType audio/mp4 .m4a')
        ->toContain('SetEnv no-gzip 1');

    $granted = '/^[^.]+\.(jpe?g|png|webp|avif|pdf|mp3|m4a)$/i';

    foreach (['ab12cd.jpg', 'ab12cd-640.webp', 'ab12cd.M4A', 'ab12cd.pdf'] as $name) {
        expect(preg_match($granted, $name))->toBe(1);
    }

    foreach (['kabuk.php', 'kabuk.php.jpg', 'x.phtml', '.htaccess', 'x.svg', 'x.html', 'x.jpg.php'] as $name) {
        expect(preg_match($granted, $name))->toBe(0);
    }
})->group('TG-ENV-08', 'TG-SEC-11');
