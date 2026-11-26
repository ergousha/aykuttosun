<?php

declare(strict_types=1);

use App\Models\User;
use App\Support\Csp\ContentSecurityPolicy;
use App\Support\Deployment\PostDeploy;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;

function cspNonceOf(TestResponse $response): string
{
    preg_match("/'nonce-([A-Za-z0-9_-]+)'/", (string) $response->headers->get('Content-Security-Policy'), $match);

    return $match[1] ?? '';
}

/**
 * CSP ihlali gerilemesi (statik): her <script> etiketi yanıtın nonce'unu taşır, satır içi olay işleyicisi
 * (onclick=…) ve javascript: adresi yoktur. Gerçek tarayıcı denetimi: tests/Browser/csp-probe.mjs.
 *
 * @return list<string> sorunlu etiketler
 */
function cspProblems(TestResponse $response): array
{
    $nonce = cspNonceOf($response);
    $html = (string) $response->getContent();
    $problems = [];

    preg_match_all('/<script\b[^>]*>/i', $html, $scripts);

    foreach ($scripts[0] as $tag) {
        if (! str_contains($tag, 'nonce="'.$nonce.'"')) {
            $problems[] = $tag;
        }
    }

    preg_match_all('/<[a-z][^>]*\son[a-z]+\s*=\s*["\'][^>]*>/i', $html, $handlers);
    preg_match_all('/(?:href|src|action)\s*=\s*["\']\s*javascript:/i', $html, $javascriptUrls);

    return [...$problems, ...$handlers[0], ...$javascriptUrls[0]];
}

beforeEach(function (): void {
    Route::middleware('site')->get('/_test/nonce', fn () => response(
        Blade::render('<!doctype html><html><body><script nonce="{{ csp_nonce() }}">1</script></body></html>'),
    )->header('Content-Type', 'text/html; charset=utf-8'));
});

test('ziyaretçi sayfaları katı, nonce tabanlı CSP ve güvenlik başlıklarını taşır', function (): void {
    $response = $this->get('/')->assertOk();
    $csp = (string) $response->headers->get('Content-Security-Policy');

    expect($csp)->toContain("default-src 'self'")
        ->toContain("script-src 'self' 'nonce-".cspNonceOf($response)."'")
        ->toContain("object-src 'none'")
        ->toContain("base-uri 'self'")
        ->toContain("frame-ancestors 'none'")
        ->not->toContain('unsafe-inline')
        ->not->toContain('unsafe-eval')
        ->and(cspNonceOf($response))->toHaveLength(24);

    $response->assertHeader('X-Content-Type-Options', 'nosniff')
        ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Permissions-Policy')
        ->assertHeaderMissing('X-Powered-By')
        ->assertHeaderMissing('Strict-Transport-Security');
})->group('TG-SEC-09');

test('önbellekten sunulan (HIT) sayfa da başlıkları ve yeni bir nonce alır', function (): void {
    $miss = $this->get('/_test/nonce')->assertHeader('X-Page-Cache', 'MISS');
    app()->forgetScopedInstances(); // sunucuda her istek yeni bir süreçtir
    $hit = $this->get('/_test/nonce')->assertHeader('X-Page-Cache', 'HIT');

    expect(cspNonceOf($hit))->not->toBe(cspNonceOf($miss))
        ->and($hit->getContent())->toContain('nonce="'.cspNonceOf($hit).'"')
        ->and($hit->getContent())->not->toContain(cspNonceOf($miss))
        ->and(cspProblems($miss))->toBe([])
        ->and(cspProblems($hit))->toBe([]);

    $hit->assertHeader('X-Frame-Options', 'DENY')->assertHeader('X-Content-Type-Options', 'nosniff');
})->group('TG-SEC-09', 'TG-APP-24');

test('bakım sayfası (down --render) her istekte taze nonce ile sunulur', function (): void {
    // Deploy sonrası adımlar bakım modunu App\Support\Deployment\PostDeploy::DOWN_OPTIONS ile açar. Bakım
    // dosyaları geçici bir storage dizinine yazılır; çalışma kopyasındaki (geliştirme sitesi) storage değişmez.
    $sandbox = sys_get_temp_dir().'/maintenance-nonce-'.bin2hex(random_bytes(6));
    mkdir($sandbox.'/framework', 0755, true);
    $this->app->useStoragePath($sandbox);
    config(['app.maintenance.driver' => 'file']);

    Artisan::call('down', PostDeploy::DOWN_OPTIONS);

    try {
        app()->forgetScopedInstances();
        $response = $this->get('/')->assertStatus(503);

        expect($response->getContent())->toContain('Kısa bir bakım çalışması')
            ->toContain('nonce="'.cspNonceOf($response).'"')
            ->and(cspProblems($response))->toBe([]);
    } finally {
        Artisan::call('up');
        (new Filesystem)->deleteDirectory($sandbox);
    }
})->group('TG-SEC-09', 'TG-SEC-18', 'TG-ENV-10');

test('HTTPS yanıtları 1 yıllık HSTS taşır', function (): void {
    $this->get('https://localhost/')
        ->assertHeader('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
})->group('TG-SEC-09');

test('HTTPS zorunluyken HTTP istekleri HTTPS adresine yönlenir', function (): void {
    config(['security.force_https' => true]);

    $this->get('http://localhost/makaleler?sayfa=2')->assertStatus(301)->assertRedirect('https://localhost/makaleler?sayfa=2');
    $this->post('http://localhost/panel/logout')->assertStatus(308);
    $this->get('https://localhost/')->assertOk();
})->group('TG-SEC-09');

test('önizleme rotası yalnızca aynı kökenden çerçevelenebilir', function (): void {
    Route::middleware('web')->get('/onizleme/{type}/{id}', fn (): string => 'önizleme');

    // Hiçbir modülün sahiplenmediği tür: /onizleme/makale/{id} gibi modül rotaları imza ister.
    $response = $this->get('/onizleme/test-turu/1')->assertOk()->assertHeader('X-Frame-Options', 'SAMEORIGIN');

    expect($response->headers->get('Content-Security-Policy'))->toContain("frame-ancestors 'self'")
        ->not->toContain("frame-ancestors 'none'");
})->group('TG-SEC-09');

test('hata yanıtları da güvenlik başlıklarını taşır', function (): void {
    $this->get('/olmayan-sayfa')->assertNotFound()
        ->assertHeader('X-Frame-Options', 'DENY')
        ->assertHeader('Content-Security-Policy');
})->group('TG-SEC-09');

test('panel gevşetmeleri yalnızca /panel altındadır', function (): void {
    $site = (string) $this->get('/')->headers->get('Content-Security-Policy');
    $panel = (string) $this->get('/panel/login')->headers->get('Content-Security-Policy');

    expect($panel)->toContain("'unsafe-eval'")
        ->toContain("style-src 'self' 'unsafe-inline'")
        ->toContain("frame-src 'self'")
        ->toContain("frame-ancestors 'none'")
        ->toContain("object-src 'none'")
        // Yükleme önizlemesi (FilePond) blob: görsel kullanır; sitede blob: yoktur (K-BD-06).
        ->toContain("img-src 'self' data: blob:")
        ->toContain("worker-src 'self' blob:")
        ->and($site)->not->toContain("'unsafe-eval'")
        ->not->toContain('blob:')
        ->not->toContain("'unsafe-inline'")
        ->toContain('frame-src https://www.youtube-nocookie.com;');
})->group('TG-SEC-09');

test('panel sayfalarında nonce\'suz betik, satır içi olay işleyicisi veya javascript: adresi yoktur', function (string $url): void {
    $admin = User::factory()->admin()->create();
    $response = $this->actingAs($admin)->get(str_replace('{id}', (string) $admin->id, $url))->assertOk();

    expect(cspProblems($response))->toBe([]);
})->with([
    '/panel',
    '/panel/users',
    '/panel/users/create',
    '/panel/users/{id}/edit',
    '/panel/audit-logs',
    '/panel/profile',
    '/panel/medya',
    '/panel/menuler',
    '/panel/menuler/create',
    '/panel/iletisim-kanallari',
    '/panel/iletisim-kanallari/create',
    '/panel/ayarlar',
    '/panel/mesaj-sablonlari',
    '/panel/mesaj-sablonlari/create',
    '/panel/whatsapp-gonderimi',
    '/panel/whatsapp-ayarlari',
])->group('TG-SEC-09');

test('giriş ve parola sıfırlama sayfalarında nonce\'suz betik yoktur', function (string $url): void {
    expect(cspProblems($this->get($url)->assertOk()))->toBe([]);
})->with(['/panel/login', '/panel/password-reset/request'])->group('TG-SEC-09');

test('Vite geliştirme sunucusu yalnızca verildiğinde betik, stil, bağlantı, yazı tipi ve görsel kaynaklarına eklenir', function (): void {
    $policy = new ContentSecurityPolicy(['script-src' => ["'self'", '{nonce}'], 'connect-src' => ["'self'"], 'font-src' => ["'self'"], 'img-src' => ["'self'"], 'media-src' => ["'self'"]], [], ['http://localhost:5173']);

    expect($policy->forSite('abc'))->toBe("script-src 'self' 'nonce-abc' http://localhost:5173; connect-src 'self' http://localhost:5173 ws://localhost:5173; font-src 'self' http://localhost:5173; img-src 'self' http://localhost:5173; media-src 'self'")
        ->and(config('app.env'))->toBe('testing')
        ->and(app(ContentSecurityPolicy::class)->forSite('abc'))->not->toContain('5173');
})->group('TG-SEC-09');
