<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Http;

/*
| TG-ENV-08 ve TG-APP-21 (medya diski): public/media altındaki dosyalar Apache tarafından statik sunulur.
| PHP çalıştırılmaz; HTTP Range istekleri 206 ile yanıtlanır (Laravel bunun için kod içermez).
|
| Gerçek Apache denetimi: SMOKE_BASE_URL verilirse (ör. çalışan web konteyneri http://localhost:8082 ve
| aynı çalışma dizini) test public/media altına geçici dosyalar koyup Apache'ye istek atar. Verilmezse bu
| testler atlanır; kurallar aşağıdaki şablon testleriyle her koşuda denetlenir.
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

describe('gerçek Apache', function (): void {
    beforeEach(function (): void {
        $base = getenv('SMOKE_BASE_URL');

        if (! is_string($base) || $base === '') {
            $this->markTestSkipped('SMOKE_BASE_URL verilmedi (çalışan Apache gerekir).');
        }

        $this->base = rtrim($base, '/');
        $this->directory = 'zz'.bin2hex(random_bytes(4));
        $this->path = public_path('media/'.$this->directory);
        mkdir($this->path, 0755, true);
    });

    afterEach(function (): void {
        if (property_exists($this, 'path') && $this->path !== null && is_dir($this->path)) {
            array_map(unlink(...), glob($this->path.'/*') ?: []);
            rmdir($this->path);
        }
    });

    test('public/media altındaki .php dosyası çalıştırılmaz', function (): void {
        file_put_contents($this->path.'/kabuk.php', "<?php echo 'CALISTI-'.(6*7);");
        file_put_contents($this->path.'/kabuk.php.jpg', "<?php echo 'CALISTI-'.(6*7);");
        file_put_contents($this->path.'/kabuk.phtml', "<?php echo 'CALISTI-'.(6*7);");

        foreach (['kabuk.php', 'kabuk.php.jpg', 'kabuk.phtml'] as $name) {
            $response = Http::get($this->base.'/media/'.$this->directory.'/'.$name);

            expect($response->status())->toBe(403)
                ->and($response->body())->not->toContain('CALISTI-42');
        }
    })->group('TG-ENV-08');

    test('mp3 dosyasında Range isteği 206 ve doğru Content-Range döner', function (): void {
        $bytes = str_repeat("\xFF\xFB\x90\x00".str_repeat("\x00", 413), 30);
        file_put_contents($this->path.'/0123abcd.mp3', $bytes);
        $url = $this->base.'/media/'.$this->directory.'/0123abcd.mp3';

        $partial = Http::withHeaders(['Range' => 'bytes=0-99'])->get($url);
        $full = Http::get($url);

        expect($partial->status())->toBe(206)
            ->and($partial->header('Content-Range'))->toBe('bytes 0-99/'.strlen($bytes))
            ->and($partial->header('Content-Length'))->toBe('100')
            ->and($partial->header('Content-Type'))->toBe('audio/mpeg')
            ->and($partial->body())->toBe(substr($bytes, 0, 100))
            ->and($full->status())->toBe(200)
            ->and($full->header('Accept-Ranges'))->toBe('bytes')
            ->and($full->header('X-Content-Type-Options'))->toBe('nosniff');
    })->group('TG-APP-21');
});
