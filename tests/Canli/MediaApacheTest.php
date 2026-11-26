<?php

declare(strict_types=1);

use GuzzleHttp\Client;

/*
| TG-ENV-08 ve TG-APP-21: public/media altındaki dosyaları gerçek Apache'nin nasıl sunduğu.
|
| Bu dizin (tests/Canli) phpunit.xml'deki test takımlarında YOKTUR; `bin/test` onu koşmaz. `bin/senaryo`
| (dolayısıyla `make senaryo` ve CI'daki test-senaryo işi) geçici uygulama konteyneri ayağa kalkınca bu
| testleri AYNI konteynerde, Apache'ye http://127.0.0.1 ile koşar (K-BD-05): dosyaları yazan PHP ile onları
| sunan Apache aynı public/media'yı (tmpfs, app:prepare-directories'in .htaccess'i dahil) görür.
| Laravel uygulaması başlatılmaz ve veritabanı kullanılmaz; istekler doğrudan Guzzle ile atılır (Http facade'ı
| testlerde dış isteği engeller, OutboundAllowlist de iç adresi kabul etmez).
*/

beforeEach(function (): void {
    $base = getenv('SMOKE_BASE_URL');

    if (! is_string($base) || $base === '') {
        throw new RuntimeException('SMOKE_BASE_URL verilmedi. Bu testler bin/senaryo içinden çalışan Apache ile koşar.');
    }

    $this->base = rtrim($base, '/');
    $this->http = new Client(['http_errors' => false, 'timeout' => 10]);
    $this->directory = 'zz'.bin2hex(random_bytes(4));
    $this->path = dirname(__DIR__, 2).'/public/media/'.$this->directory;
    mkdir($this->path, 0755, true);
});

afterEach(function (): void {
    if (property_exists($this, 'path') && $this->path !== null && is_dir($this->path)) {
        array_map(unlink(...), glob($this->path.'/*') ?: []);
        rmdir($this->path);
    }
});

test('public/media altındaki .php dosyası çalıştırılmaz', function (): void {
    foreach (['kabuk.php', 'kabuk.php.jpg', 'kabuk.phtml'] as $name) {
        file_put_contents($this->path.'/'.$name, "<?php echo 'CALISTI-'.(6*7);");

        $response = $this->http->get($this->base.'/media/'.$this->directory.'/'.$name);

        expect($response->getStatusCode())->toBe(403)
            ->and((string) $response->getBody())->not->toContain('CALISTI-42');
    }

    // Karşılaştırma: aynı dizindeki izinli uzantı sunulur (403 her şeyi reddettiği için değildir).
    file_put_contents($this->path.'/0123abcd.pdf', '%PDF-1.4 deneme');
    expect($this->http->get($this->base.'/media/'.$this->directory.'/0123abcd.pdf')->getStatusCode())->toBe(200);
})->group('TG-ENV-08', 'TG-SEC-11');

test('mp3 dosyasında Range isteği 206 ve doğru Content-Range döner', function (): void {
    $bytes = str_repeat("\xFF\xFB\x90\x00".str_repeat("\x00", 413), 30);
    file_put_contents($this->path.'/0123abcd.mp3', $bytes);
    $url = $this->base.'/media/'.$this->directory.'/0123abcd.mp3';

    $partial = $this->http->get($url, ['headers' => ['Range' => 'bytes=0-99']]);
    $full = $this->http->get($url);

    expect($partial->getStatusCode())->toBe(206)
        ->and($partial->getHeaderLine('Content-Range'))->toBe('bytes 0-99/'.strlen($bytes))
        ->and($partial->getHeaderLine('Content-Length'))->toBe('100')
        ->and($partial->getHeaderLine('Content-Type'))->toBe('audio/mpeg')
        ->and((string) $partial->getBody())->toBe(substr($bytes, 0, 100))
        ->and($full->getStatusCode())->toBe(200)
        ->and($full->getHeaderLine('Accept-Ranges'))->toBe('bytes')
        ->and($full->getHeaderLine('X-Content-Type-Options'))->toBe('nosniff');
})->group('TG-APP-21');

test('statik varlıklarda tek X-Content-Type-Options: nosniff başlığı döner', function (): void {
    $response = $this->http->get($this->base.'/icons/icon-192.png');

    expect($response->getStatusCode())->toBe(200)
        ->and($response->getHeaderLine('X-Content-Type-Options'))->toBe('nosniff');
})->group('TG-TST-10', 'TG-SEC-09');
