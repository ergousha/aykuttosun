<?php

declare(strict_types=1);

use App\Support\Site\BuildManifest;
use App\Support\Site\ServiceWorker;
use App\Support\Site\SiteShell;

test('manifest doğru içerik türüyle ve ayarlardaki adla sunulur', function (): void {
    settings()->set(SiteShell::SITE_NAME, 'Deneme Adı');

    $response = $this->get('/manifest.webmanifest')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/manifest+json; charset=utf-8');

    $manifest = json_decode((string) $response->getContent(), true);

    expect($manifest)->toMatchArray([
        'name' => 'Deneme Adı',
        'lang' => 'tr',
        'start_url' => '/',
        'scope' => '/',
        'display' => 'standalone',
        'theme_color' => '#0b2338',
    ])
        ->and(array_column($manifest['icons'], 'src'))->toContain('/icons/icon-192.png', '/icons/maskable-512.png')
        ->and(array_column($manifest['shortcuts'], 'url'))->toBe(['/sohbetler', '/sozler', '/yazilar']);

    foreach (array_column($manifest['icons'], 'src') as $icon) {
        expect(public_path(ltrim($icon, '/')))->toBeFile();
    }
})->group('TG-APP-23');

test('service worker JavaScript olarak, önbelleğe alınmadan ve kök kapsamla sunulur', function (): void {
    $response = $this->get('/sw.js')
        ->assertOk()
        ->assertHeader('Content-Type', 'application/javascript; charset=utf-8')
        ->assertHeader('Service-Worker-Allowed', '/');

    expect($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($this->get('/sw.js')->headers->get('X-Page-Cache'))->not->toBe('HIT');

    $script = (string) $response->getContent();
    preg_match('/^const SW_CONFIG = (.*);$/m', $script, $match);
    $config = json_decode($match[1] ?? '', true);

    expect($config['shell'])->toContain('/', '/cevrimdisi', '/manifest.webmanifest', '/brand/svg/aykut-tosun-yatay-altin-krem.svg')
        ->and($config['bypass'])->toContain('/panel', '/livewire', '/_test', '/onizleme')
        ->and($config['version'])->toMatch('/^[0-9a-f]{12}$/')
        ->and($script)
        ->toContain("if (request.method !== 'GET') return;")
        ->toContain("request.mode === 'navigate'")
        ->toContain('networkFirstPage')
        ->toContain('no-store');
})->group('TG-APP-23');

test('service worker sürümü her derlemede değişir ve derlenmiş dosyaları kabuğa ekler', function (): void {
    $dir = sys_get_temp_dir().'/b3-sw-'.bin2hex(random_bytes(4));
    mkdir($dir);
    $manifestPath = $dir.'/manifest.json';
    $source = resource_path(ServiceWorker::SOURCE);

    file_put_contents($manifestPath, json_encode([
        'resources/js/site.js' => ['file' => 'assets/site-AAA.js', 'isEntry' => true],
        'resources/css/site.css' => ['file' => 'assets/site-AAA.css', 'isEntry' => true],
        'resources/css/site-extra.css' => ['file' => 'assets/site-extra-AAA.css', 'isEntry' => true],
        'resources/fonts/x.woff2' => ['file' => 'assets/x-AAA.woff2'],
    ]));
    $first = new ServiceWorker(new BuildManifest($manifestPath), $source, '/brand/logo.svg')->config();

    file_put_contents($manifestPath, json_encode([
        'resources/js/site.js' => ['file' => 'assets/site-BBB.js', 'isEntry' => true],
    ]));
    $second = new ServiceWorker(new BuildManifest($manifestPath), $source, '/brand/logo.svg')->config();

    $missing = new ServiceWorker(new BuildManifest($dir.'/yok.json'), $source, '/brand/logo.svg')->config();

    unlink($manifestPath);
    rmdir($dir);

    expect($first['assets'])->toBe(['/build/assets/site-AAA.css', '/build/assets/site-extra-AAA.css', '/build/assets/site-AAA.js'])
        ->and($second['assets'])->toBe(['/build/assets/site-BBB.js'])
        ->and($second['version'])->not->toBe($first['version'])
        ->and($missing['assets'])->toBe([])
        ->and($first['shell'])->toContain('/brand/logo.svg');
})->group('TG-APP-23');

test('çevrimdışı yedek sayfası site düzeniyle sunulur', function (): void {
    $this->get('/cevrimdisi')
        ->assertOk()
        ->assertSee('İnternet bağlantısı yok')
        ->assertSee('data-test="offline-reload"', false)
        ->assertSee('noindex,follow', false);
})->group('TG-APP-23');

test('düzen kurulum davetini ve uygulama bağlantılarını içerir', function (): void {
    $html = (string) $this->get('/')->getContent();

    expect($html)
        ->toContain('id="installToast" hidden data-install-toast')
        ->toContain('data-install-dismiss')
        ->toContain('href="/uygulama"')
        ->toContain('<meta name="apple-mobile-web-app-capable" content="yes">');
})->group('TG-APP-23');

test('QR ile aç: site adresinin QR kodu sunucuda satır içi SVG olarak üretilir', function (): void {
    $html = view('site.partials.qr-code', ['url' => 'https://aykuttosun.org/'])->render();

    expect($html)
        ->toContain('data-test="qr-code"')
        ->toContain('<svg role="img" aria-label="QR kod: https://aykuttosun.org/"')
        ->toContain('<path')
        ->not->toContain('<script')
        ->not->toContain('style=')
        ->toContain('https://aykuttosun.org/</p>');

    $default = view('site.partials.qr-code')->render();
    expect($default)->toContain('aria-label="QR kod: '.rtrim((string) config('app.url'), '/').'/"');
})->group('TG-APP-23');

test('site betiği servis çalışanını kaydeder, kurulum istemini ve QR/OS sekmelerini bağlar', function (): void {
    $js = file_get_contents(resource_path('js/site/service-worker.js'))
        .file_get_contents(resource_path('js/site/install.js'));

    expect($js)
        ->toContain("register('/sw.js', { scope: '/', updateViaCache: 'none' })")
        ->toContain('beforeinstallprompt')
        ->toContain('appinstalled')
        ->toContain('[data-os-tab]')
        ->toContain("store.set(TOAST_KEY, 'x')");
})->group('TG-APP-23');

test('sitenin derlenmiş CSS/JS dosyaları kırpılmayan kabuk önbelleğine yazılır', function (): void {
    $script = (string) file_get_contents(resource_path(ServiceWorker::SOURCE));

    // Kurulumda yalnızca sürümlü kabuk önbelleği açılır; derleme çıktıları da oraya yazılır. ASSET_CACHE yalnızca
    // çalışma anındaki görsel/yazı tiplerini tutar ve kırpılır (en eski önce): kabuk dosyaları orada olsaydı ~120
    // görselden sonra silinirdi.
    preg_match("/addEventListener\\('install'.*?\\n}\\);/s", $script, $install);

    expect($install[0] ?? '')->toContain('SW_CONFIG.assets.map((url) => fetchInto(shell, url))')
        ->toContain('SW_CONFIG.shell.map((url) => fetchInto(shell, url))')
        ->not->toContain('ASSET_CACHE')
        ->and($script)->toContain('trim(ASSET_CACHE, ASSET_LIMIT)')
        ->not->toContain('trim(SHELL_CACHE');
})->group('TG-APP-23', 'TG-TST-10');

test('panel dosyaları ve panel sayfalarının istekleri service worker önbelleğine girmez', function (): void {
    $config = ServiceWorker::fromApplication(app(SiteShell::class))->config();
    $script = (string) file_get_contents(resource_path(ServiceWorker::SOURCE));

    expect($config['bypass'])->toContain('/panel', '/livewire', '/css/filament', '/js/filament', '/fonts/filament')
        ->and($script)->toContain('if (request.referrer) {')
        ->toContain('startsWithAny(referrer.pathname)');
})->group('TG-APP-23', 'TG-TST-10');

test('arama sonuçları no-store ile döner: service worker ve tarayıcı sorgulu sayfayı saklamaz', function (): void {
    $script = (string) file_get_contents(resource_path(ServiceWorker::SOURCE));

    expect((string) $this->get('/arama?q=irfan')->assertOk()->headers->get('Cache-Control'))->toContain('no-store')
        ->and((string) $this->get('/arama?q=')->assertOk()->headers->get('Cache-Control'))->toContain('no-store')
        ->and((string) $this->get('/arama')->assertOk()->headers->get('Cache-Control'))->not->toContain('no-store')
        ->and($script)->toContain('return !/no-store/i.test(cacheControl);')
        ->toContain('if (isStorable(response)) {');
})->group('TG-APP-23', 'TG-TST-10');
