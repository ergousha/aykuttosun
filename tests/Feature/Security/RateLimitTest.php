<?php

declare(strict_types=1);

use App\Filament\Auth\Login;
use App\Filament\Auth\RequestPasswordReset;
use App\Http\Middleware\StrictThrottle;
use App\Providers\SecurityServiceProvider;
use App\Support\Http\NamedRateLimit;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\DatabaseStore;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Cache\Repository;
use Illuminate\Database\QueryException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Livewire\Livewire;

function requestFrom(string $ip): Request
{
    return Request::create('/', 'POST', server: ['REMOTE_ADDR' => $ip]);
}

test('giriş, parola sıfırlama, katılım ve arama için IP başına dakikalık sınırlar tanımlıdır', function (string $name, int $perMinute): void {
    $limit = RateLimiter::limiter($name)?->__invoke(requestFrom('203.0.113.5'));

    expect($limit)->toBeInstanceOf(Limit::class)
        ->and($limit->maxAttempts)->toBe($perMinute)
        ->and($limit->decaySeconds)->toBe(60)
        ->and($limit->key)->toBe('203.0.113.5');
})->with([
    ['login', 10],
    ['password-reset', 5],
    ['katilim', 5],
    ['arama', 30],
])->group('TG-SEC-10');

test('sınır IP başınadır ve bir dakika sonra açılır', function (): void {
    $limiter = app(NamedRateLimit::class);

    foreach (range(1, SecurityServiceProvider::RATE_LIMITS['arama']) as $i) {
        expect($limiter->attempt('arama', requestFrom('198.51.100.1')))->toBeNull();
    }

    expect($limiter->attempt('arama', requestFrom('198.51.100.1')))->toBeBetween(1, 60)
        ->and($limiter->attempt('arama', requestFrom('198.51.100.2')))->toBeNull();

    $this->travel(61)->seconds();
    expect($limiter->attempt('arama', requestFrom('198.51.100.1')))->toBeNull();
})->group('TG-SEC-10');

test('rotaya StrictThrottle:katilim ile bağlanan sınır 429 döner (Retry-After ile)', function (): void {
    Route::middleware(['web', StrictThrottle::class.':katilim'])->post('/_test/katilim', fn (): string => 'tamam');

    foreach (range(1, 5) as $i) {
        $this->post('/_test/katilim')->assertOk();
    }

    $this->post('/_test/katilim')->assertStatus(429)->assertHeader('Retry-After');
    $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])->post('/_test/katilim')->assertOk();
})->group('TG-SEC-10');

test('katılım ve arama rotaları StrictThrottle kullanır; Laravel throttle\'ı (önce denetle, sonra say) kullanılmaz', function (string $route, string $name): void {
    $middleware = Route::getRoutes()->getByName($route)?->gatherMiddleware() ?? [];

    expect($middleware)->toContain(StrictThrottle::class.':'.$name)
        ->and(array_filter($middleware, static fn (mixed $item): bool => is_string($item) && str_starts_with($item, 'throttle:')))->toBe([]);
})->with([
    ['site.etkinlikler.tevhidhane.basvur', 'katilim'],
    ['site.arama', 'arama'],
])->group('TG-SEC-10', 'TG-TST-10');

test('hız sınırı sayaçları atomik artıran veritabanı deposundadır (dosya deposunun artırması kilitsizdir)', function (): void {
    expect(config('cache.limiter'))->toBe('database')
        ->and(Cache::store(config('cache.limiter'))->getStore())->toBeInstanceOf(DatabaseStore::class);

    RateLimiter::increment('atomik-deneme', 60);

    expect(DB::table('cache')->where('key', 'like', '%atomik-deneme')->count())->toBe(1);
})->group('TG-SEC-10', 'TG-TST-10');

test('istek önce atomik olarak sayılır, sonra sınırla karşılaştırılır; sayaç hiçbir zaman ezilmez (eşzamanlılık)', function (): void {
    // Sayaç deposunun işlemlerini kaydeden depo. Laravel throttle'ının yarışları: önce-denetle-sonra-say (get → put) ve
    // RateLimiter::increment()'in sayacı put() ile 1'e ezmesi. Burada yalnızca atomik add() ve increment() olmalı.
    $spy = new class extends ArrayStore
    {
        /** @var list<string> */
        public array $calls = [];

        public function add(string $key, mixed $value, int $seconds): bool
        {
            $this->calls[] = 'add';

            if ($this->get($key) !== null) {
                return false;
            }

            return $this->put($key, $value, $seconds);
        }

        public function increment($key, $value = 1)
        {
            $this->calls[] = 'increment';

            return parent::increment($key, $value);
        }

        public function put($key, $value, $seconds)
        {
            $this->calls[] = $this->calls === [] || end($this->calls) !== 'add' ? 'put' : 'add:put';

            return parent::put($key, $value, $seconds);
        }
    };
    Cache::extend('sayac-casusu', static fn (): Repository => Cache::repository($spy));
    config(['cache.stores.casus' => ['driver' => 'sayac-casusu'], 'cache.limiter' => 'casus']);
    $limit = app(NamedRateLimit::class);

    foreach (range(1, 5) as $i) {
        expect($limit->attempt('katilim', requestFrom('192.0.2.7')))->toBeNull();
    }

    expect($limit->attempt('katilim', requestFrom('192.0.2.7')))->toBeBetween(1, 60)
        ->and(array_values(array_unique($spy->calls)))->toBe(['add', 'add:put', 'increment']);

    // Rotada da: istek denetimden önce sayılır, başka işlem yoktur.
    Route::middleware(['web', StrictThrottle::class.':katilim'])->post('/_test/katilim-sira', fn (): string => 'tamam');
    $spy->calls = [];
    $this->withServerVariables(['REMOTE_ADDR' => '192.0.2.8'])->post('/_test/katilim-sira')->assertOk();

    expect($spy->calls)->toBe(['add', 'add:put', 'add', 'add:put', 'increment']);
})->group('TG-SEC-10', 'TG-TST-10');

test('sayarken kilitlenme (deadlock) olursa sayma baştan denenir; istek bir kez sayılır', function (): void {
    // Pencere dönerken süresi dolan satırın silinmesiyle eşzamanlı INSERT IGNORE MariaDB'de kilitlenebiliyordu (500).
    $flaky = new class extends ArrayStore
    {
        public int $failures = 2;

        public function add(string $key, mixed $value, int $seconds): bool
        {
            if ($this->failures > 0) {
                $this->failures--;

                throw new QueryException('mariadb', 'insert ignore into `cache`', [], new PDOException('SQLSTATE[40001]: Serialization failure: 1213 Deadlock found when trying to get lock; try restarting transaction'));
            }

            return $this->get($key) === null && $this->put($key, $value, $seconds);
        }
    };
    Cache::extend('kilitlenen', static fn (): Repository => Cache::repository($flaky));
    config(['cache.stores.kilitlenen' => ['driver' => 'kilitlenen'], 'cache.limiter' => 'kilitlenen']);

    expect(app(NamedRateLimit::class)->attempt('katilim', requestFrom('192.0.2.9')))->toBeNull()
        ->and($flaky->failures)->toBe(0)
        ->and($flaky->get('named-rate-limit:'.hash('sha256', 'katilim|192.0.2.9')))->toBe(1);
})->group('TG-SEC-10', 'TG-TST-10');

test('parola sıfırlama isteği IP başına sınırlıdır', function (): void {
    Notification::fake();
    Filament::setCurrentPanel(Filament::getPanel('panel'));

    foreach (range(1, 5) as $i) {
        Livewire::test(RequestPasswordReset::class)->fillForm(['email' => "kisi{$i}@ornek.test"])->call('request');
    }

    Livewire::test(RequestPasswordReset::class)->fillForm(['email' => 'kisi6@ornek.test'])->call('request');

    FilamentNotification::assertNotified(__('filament-panels::auth/pages/password-reset/request-password-reset.notifications.throttled.title', [
        'seconds' => 60,
        'minutes' => 1,
    ]));
})->group('TG-SEC-10');

test('giriş isteği IP başına sınırlıdır', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('panel'));

    // Hatalı giriş koruması 5 hatada devreye girer; sınırı ayrı ölçmek için sayaç doğrudan doldurulur.
    foreach (range(1, SecurityServiceProvider::RATE_LIMITS['login']) as $i) {
        app(NamedRateLimit::class)->attempt(Login::RATE_LIMITER, request());
    }

    Livewire::test(Login::class)
        ->fillForm(['email' => 'biri@ornek.test', 'password' => 'herhangi-parola'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    FilamentNotification::assertNotified(__('filament-panels::auth/pages/login.notifications.throttled.title', ['seconds' => 60, 'minutes' => 1]));
    $this->assertGuest();
})->group('TG-SEC-10');
