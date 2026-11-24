<?php

declare(strict_types=1);

use App\Support\Deployment\ReleaseState;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Facades\DB;

// RELEASE deploy sonrası adımlarla ortak okuyucudan (ReleaseState) okunur; testler deponun köküne yazmaz.
beforeEach(function (): void {
    $this->releaseFile = sys_get_temp_dir().'/health-release-'.bin2hex(random_bytes(6));
    $this->app->instance(ReleaseState::class, new ReleaseState($this->app, new Filesystem, $this->releaseFile));
});

afterEach(function (): void {
    @unlink($this->releaseFile);
});

test('/health sürüm, veritabanı ve migration durumunu döner; gizli bilgi içermez', function (): void {
    $response = $this->getJson('/health')->assertOk();

    expect($response->json())->toBe([
        'status' => 'ok',
        'release' => 'dev',
        'checks' => ['database' => 'ok', 'migrations' => 'ok'],
    ]);

    $body = (string) $response->getContent();

    foreach ([config('database.connections.mariadb.password'), config('database.connections.mariadb.database'), config('app.key'), PHP_VERSION, app()->version()] as $secret) {
        expect($body)->not->toContain((string) $secret);
    }

    $response->assertHeader('Cache-Control', 'no-store, private')->assertHeaderMissing('Set-Cookie');
})->group('TG-ENV-06');

test('sürüm, deploy\'un yazdığı RELEASE dosyasındaki commit kimliğidir', function (string $content, string $release): void {
    file_put_contents($this->releaseFile, $content);

    expect($this->getJson('/health')->json('release'))->toBe($release);
})->with([
    'tam commit' => ["9f2c1e7b4a6d8e0f1a2b3c4d5e6f708192a3b4c5\n", '9f2c1e7b4a6d8e0f1a2b3c4d5e6f708192a3b4c5'],
    'kısa commit' => ['6559DA2', '6559da2'],
    'geçersiz içerik yansıtılmaz' => ['<script>alert(1)</script>', 'dev'],
    'boş dosya' => ['', 'dev'],
])->group('TG-ENV-06');

test('bekleyen migration varsa 503 döner', function (): void {
    DB::table('migrations')->where('migration', '2026_11_23_001000_create_login_attempts_table')->delete();

    $this->getJson('/health')->assertStatus(503)->assertJson([
        'status' => 'error',
        'checks' => ['database' => 'ok', 'migrations' => 'pending'],
    ]);
})->group('TG-ENV-06');

test('veritabanına bağlanılamazsa 503 döner', function (): void {
    $default = config('database.default');
    config([
        'database.connections.bozuk' => [...config('database.connections.mariadb'), 'host' => '127.0.0.1', 'port' => 1],
        'database.default' => 'bozuk',
    ]);

    try {
        $this->getJson('/health')->assertStatus(503)->assertExactJson([
            'status' => 'error',
            'release' => 'dev',
            'checks' => ['database' => 'error', 'migrations' => 'unknown'],
        ]);
    } finally {
        config(['database.default' => $default]);
        DB::purge('bozuk');
    }
})->group('TG-ENV-06');

test('/health tam sayfa önbelleğine alınmaz', function (): void {
    $this->get('/health')->assertOk();

    expect($this->get('/health')->assertOk()->headers->get('X-Page-Cache'))->not->toBe('HIT');
})->group('TG-ENV-06');
