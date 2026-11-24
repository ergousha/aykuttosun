<?php

declare(strict_types=1);

use App\Support\Deployment\ArtisanRunner;
use App\Support\Deployment\PostDeploy;
use App\Support\Deployment\ReleaseState;
use App\Support\PageCache\PageCache;
use Illuminate\Console\Scheduling\CallbackEvent;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Contracts\Foundation\MaintenanceMode;
use Illuminate\Filesystem\Filesystem;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Psr\Log\LoggerInterface;
use Tests\Support\Deployment\CollectingLogger;
use Tests\Support\Deployment\RecordingArtisanRunner;

/*
| Deploy sonrası adımlar (TG §10.3 adım 5, TG-ENV-10): RELEASE değişince bakım modu, migrate, önbellekler,
| tam sayfa önbelleği; aynı süreçte, harici komutsuz (TG-ARC-01). Gerçek komutlarla uçtan uca deneme:
| tests/Feature/Deploy/PostDeployIntegrationTest.php.
*/

beforeEach(function (): void {
    $this->deployDir = sys_get_temp_dir().'/post-deploy-'.bin2hex(random_bytes(6));
    mkdir($this->deployDir);

    config(['app.maintenance.driver' => 'array']);
    $this->app->forgetInstance(MaintenanceMode::class);

    $this->releaseState = new ReleaseState(
        $this->app,
        new Filesystem,
        $this->deployDir.'/RELEASE',
        $this->deployDir.'/state/release-state.json',
    );
    $this->app->instance(ReleaseState::class, $this->releaseState);

    $this->runner = new RecordingArtisanRunner($this->app);
    $this->app->instance(ArtisanRunner::class, $this->runner);

    $this->logger = new CollectingLogger;
    $this->app->instance(LoggerInterface::class, $this->logger);

    $this->writeRelease = function (string $release): void {
        file_put_contents($this->deployDir.'/RELEASE', $release.PHP_EOL);
    };
});

afterEach(function (): void {
    (new Filesystem)->deleteDirectory($this->deployDir);
    Carbon::setTestNow();
});

const FULL_SEQUENCE = ['down', 'app:prepare-directories', 'migrate', 'config:cache', 'route:cache', 'view:cache', 'up'];

test('RELEASE dosyası yoksa hiçbir adım çalışmaz', function (): void {
    $result = app(PostDeploy::class)->run();

    expect($result->status)->toBe('skipped')
        ->and($this->runner->calls)->toBe([]);
})->group('TG-ENV-10');

test('yeni sürümde adımlar sırayla, bakım modu içinde çalışır ve tam sayfa önbelleği yenilenir', function (): void {
    ($this->writeRelease)('3f2a9c1d0e4b5a6978877665544332211aabbccd');
    $versionBefore = app(PageCache::class)->version();

    $result = app(PostDeploy::class)->run();

    expect($result->status)->toBe('applied')
        ->and($result->release)->toBe('3f2a9c1d0e4b5a6978877665544332211aabbccd')
        ->and($this->runner->commands())->toBe(FULL_SEQUENCE)
        ->and($this->runner->calls[0]['parameters'])->toBe(['--render' => 'errors::503', '--retry' => 60])
        ->and($this->runner->calls[2]['parameters'])->toBe(['--force' => true])
        ->and(app()->isDownForMaintenance())->toBeFalse()
        ->and(app(PageCache::class)->version())->toBeGreaterThan($versionBefore)
        ->and($this->releaseState->read()['applied'])->toBe('3f2a9c1d0e4b5a6978877665544332211aabbccd')
        ->and($this->logger->messages('info'))->toContain('Deploy sonrası adımlar tamamlandı.');
})->group('TG-ENV-10', 'TG-ARC-01');

test('aynı sürüm ikinci kez uygulanmaz; RELEASE değişince yeniden uygulanır', function (): void {
    ($this->writeRelease)('aaaaaaa');
    app(PostDeploy::class)->run();
    $this->runner->reset();

    expect(app(PostDeploy::class)->run()->status)->toBe('skipped')
        ->and($this->runner->calls)->toBe([]);

    ($this->writeRelease)('bbbbbbb');

    expect(app(PostDeploy::class)->run()->status)->toBe('applied')
        ->and($this->runner->commands())->toBe(FULL_SEQUENCE)
        ->and($this->releaseState->read()['applied'])->toBe('bbbbbbb');
})->group('TG-ENV-10');

test('migration başarısız olursa site bakım modunda bırakılmaz ve hata kaydedilir', function (): void {
    ($this->writeRelease)('ccccccc');
    $this->runner->failOn('migrate');
    $versionBefore = app(PageCache::class)->version();

    $result = app(PostDeploy::class)->run();
    $state = $this->releaseState->read();

    expect($result->status)->toBe('failed')
        ->and($result->message)->toContain('migration adımı başarısız')
        ->and($this->runner->commands())->toBe(['down', 'app:prepare-directories', 'migrate', 'up'])
        ->and(app()->isDownForMaintenance())->toBeFalse()
        ->and(app(PageCache::class)->version())->toBeGreaterThan($versionBefore)
        ->and($state['applied'])->toBeNull()
        ->and($state['failed_release'])->toBe('ccccccc')
        ->and($state['failures'])->toBe(1)
        ->and($state['last_error'])->toContain('migrate')
        ->and($this->logger->messages('error'))->toBe(['Deploy sonrası adımlar başarısız oldu; site bakım modundan çıkarılıyor.']);
})->group('TG-ENV-10');

test('başarısız sürüm 5 dakika arayla en çok 3 kez denenir; --force her zaman çalıştırır', function (): void {
    Carbon::setTestNow('2026-11-24 10:00:00');
    ($this->writeRelease)('ddddddd');
    $this->runner->failOn('migrate');

    expect(app(PostDeploy::class)->run()->status)->toBe('failed');

    // Bekleme süresi dolmadan yeniden denenmez.
    $this->runner->reset();
    Carbon::setTestNow('2026-11-24 10:04:00');
    expect(app(PostDeploy::class)->run()->status)->toBe('skipped')
        ->and($this->runner->calls)->toBe([]);

    Carbon::setTestNow('2026-11-24 10:06:00');
    expect(app(PostDeploy::class)->run()->status)->toBe('failed');
    Carbon::setTestNow('2026-11-24 10:12:00');
    expect(app(PostDeploy::class)->run()->status)->toBe('failed')
        ->and($this->releaseState->read()['failures'])->toBe(3);

    // Üç başarısız denemeden sonra durur.
    $this->runner->reset();
    Carbon::setTestNow('2026-11-24 11:00:00');
    $skipped = app(PostDeploy::class)->run();
    expect($skipped->status)->toBe('skipped')
        ->and($skipped->message)->toContain('3 kez başarısız')
        ->and($this->runner->calls)->toBe([]);

    // Sorun giderilince elle zorlanabilir.
    $this->runner->succeedOn('migrate');
    expect(app(PostDeploy::class)->run(force: true)->status)->toBe('applied')
        ->and($this->releaseState->read()['failures'])->toBe(0);
})->group('TG-ENV-10');

test('önbellek adımı başarısız olursa config ve route önbelleği silinir', function (): void {
    ($this->writeRelease)('eeeeeee');
    $this->runner->failOn('route:cache');

    $result = app(PostDeploy::class)->run();

    expect($result->status)->toBe('failed')
        ->and($result->message)->toContain('önbellek adımı başarısız')
        ->and($this->runner->commands())->toBe([
            'down', 'app:prepare-directories', 'migrate', 'config:cache', 'route:cache', 'config:clear', 'route:clear', 'up',
        ])
        ->and(app()->isDownForMaintenance())->toBeFalse();
})->group('TG-ENV-10');

test('deploy öncesinde elle açılmış bakım modu açık bırakılır', function (): void {
    ($this->writeRelease)('fffffff');
    app()->maintenanceMode()->activate(['time' => time()]);

    $result = app(PostDeploy::class)->run();

    expect($result->status)->toBe('applied')
        ->and($this->runner->commands())->toBe(['app:prepare-directories', 'migrate', 'config:cache', 'route:cache', 'view:cache'])
        ->and(app()->isDownForMaintenance())->toBeTrue()
        ->and($this->logger->messages('notice'))->toBe(['Bakım modu deploy öncesinde açıktı; açık bırakıldı.']);
})->group('TG-ENV-10');

test('yarıda kalan deneme sonraki çalıştırmada tamamlanır ve bakım modu kapatılır', function (): void {
    ($this->writeRelease)('1234567');
    // Önceki süreç bakım modunu açıp migration sırasında öldü.
    $this->releaseState->markRunning('1234567', Carbon::now());
    app()->maintenanceMode()->activate(['time' => time()]);

    $result = app(PostDeploy::class)->run();

    expect($result->status)->toBe('applied')
        ->and($this->runner->commands())->toBe(['app:prepare-directories', 'migrate', 'config:cache', 'route:cache', 'view:cache', 'up'])
        ->and(app()->isDownForMaintenance())->toBeFalse()
        ->and($this->releaseState->read()['running'])->toBeNull();
})->group('TG-ENV-10');

test('başka bir süreç çalışırken (kilit) adımlar atlanır', function (): void {
    ($this->writeRelease)('7654321');
    $lock = Cache::lock(PostDeploy::LOCK, 60);
    expect($lock->get())->toBeTrue();

    $result = app(PostDeploy::class)->run();

    expect($result->status)->toBe('skipped')
        ->and($this->runner->calls)->toBe([]);

    $lock->release();
})->group('TG-ENV-10');

test('geçersiz RELEASE içeriği yok sayılır', function (string $content): void {
    file_put_contents($this->deployDir.'/RELEASE', $content);

    expect(app(PostDeploy::class)->run()->status)->toBe('skipped')
        ->and($this->runner->calls)->toBe([]);
})->with([
    'boş' => [''],
    'yalnızca boşluk' => ["  \n"],
    'çok uzun' => [str_repeat('a', 201)],
    'boşluk içeren' => ['abc def'],
])->group('TG-ENV-10');

test('app:post-deploy komutu sonucu ve çıkış kodunu bildirir', function (): void {
    $this->artisan('app:post-deploy')->assertSuccessful()->expectsOutputToContain('RELEASE dosyası yok');

    ($this->writeRelease)('9999999');
    $this->runner->failOn('migrate');

    $this->artisan('app:post-deploy')->assertFailed()->expectsOutputToContain('migration adımı başarısız');
})->group('TG-ENV-10');

test('zamanlayıcı deploy sonrası adımları her dakika, kuyruktan önce, çakışmasız ve bakım modunda da çalıştırır', function (): void {
    $events = collect(app(Schedule::class)->events());
    $names = $events->map(fn (Event $event): ?string => $event->description)->values()->all();
    $event = $events->first(fn (Event $event): bool => $event->description === 'post-deploy');

    expect($event)->toBeInstanceOf(CallbackEvent::class)
        ->and($event->getExpression())->toBe('* * * * *')
        ->and($event->withoutOverlapping)->toBeTrue()
        ->and($event->runsInMaintenanceMode())->toBeTrue()
        ->and(array_search('post-deploy', $names, true))->toBeLessThan(array_search('queue-work', $names, true));

    ($this->writeRelease)('abcdef0');
    $event->run(app());

    expect($this->releaseState->read()['applied'])->toBe('abcdef0');
})->group('TG-ENV-10', 'TG-ARC-01');
