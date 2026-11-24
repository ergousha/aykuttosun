<?php

declare(strict_types=1);

use App\Http\Middleware\ApplyTestingState;
use App\Models\Role;
use App\Models\User;
use Illuminate\Routing\RouteCollection;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Route;
use Tests\Senaryo\ScenarioDatabase;
use Tests\Senaryo\Seeders\PanelUserSeeder;

/*
| Senaryo test uç noktaları (TG-TST-05): yalnızca APP_ENV=testing iken vardır; üretimde 404.
*/

/**
 * Rotaları verilen ortamda baştan yükler (routes/web.php → routes/site/*.php).
 */
function reloadSiteRoutesIn(string $environment): void
{
    app()->detectEnvironment(fn (): string => $environment);
    Route::setRoutes(new RouteCollection);

    require base_path('routes/web.php');

    Route::getRoutes()->refreshNameLookups();
    Route::getRoutes()->refreshActionLookups();
}

test('test uç noktaları üretimde ve yerelde yoktur (404)', function (string $environment): void {
    reloadSiteRoutesIn($environment);

    expect(Route::has('testing.seed'))->toBeFalse()
        ->and(Route::has('testing.clock'))->toBeFalse()
        ->and(Route::has('home'))->toBeTrue();

    $this->postJson('/_test/seed/empty')->assertNotFound();
    $this->postJson('/_test/saat', ['ileri' => 60])->assertNotFound();
})->with(['production', 'local', 'staging'])->group('TG-TST-05');

test('test uç noktaları APP_ENV=testing iken kayıtlıdır ve oturumsuz "site" grubundadır', function (): void {
    expect(Route::has('testing.seed'))->toBeTrue()
        ->and(Route::has('testing.clock'))->toBeTrue()
        ->and(Route::getRoutes()->getByName('testing.seed')?->gatherMiddleware())->toContain('site');
})->group('TG-TST-05');

test('tohumlama veritabanını sıfırlar, rolleri kurar ve senaryonun verisini döndürür', function (): void {
    User::factory()->editor()->create(['email' => 'eski@ornek.test']);
    Cache::forever('kalinti', true);

    $response = $this->postJson('/_test/seed/panel-user', ['email' => 'yeni@ornek.test', 'role' => 'admin']);

    $response->assertOk()->assertJson([
        'senaryo' => 'panel-user',
        'veri' => ['email' => 'yeni@ornek.test', 'role' => 'admin', 'password' => PanelUserSeeder::PASSWORD],
    ]);

    $user = User::query()->sole();

    expect($user->email)->toBe('yeni@ornek.test')
        ->and($user->isAdmin())->toBeTrue()
        ->and(Hash::check(PanelUserSeeder::PASSWORD, $user->password))->toBeTrue()
        ->and(Role::query()->count())->toBe(2)
        ->and(Cache::get('kalinti'))->toBeNull();
})->group('TG-TST-05');

test('bilinmeyen senaryo 404, geçersiz ad rota dışıdır', function (): void {
    $this->postJson('/_test/seed/olmayan-senaryo')->assertNotFound()->assertJsonPath('hata', fn (string $hata): bool => str_contains($hata, 'OlmayanSenaryoSeeder'));
    $this->postJson('/_test/seed/..%2Fevil')->assertNotFound();
    $this->postJson('/_test/seed/Buyuk')->assertNotFound();
})->group('TG-TST-05');

test('yalnızca senaryo_ veya test_ önekli veritabanı sıfırlanır', function (): void {
    $connection = DB::connection();
    $original = $connection->getDatabaseName();
    User::factory()->editor()->create();

    try {
        $connection->setDatabaseName('aykuttosun');

        expect(fn () => app(ScenarioDatabase::class)->reset())->toThrow(RuntimeException::class, 'sıfırlanmaz');
        $this->postJson('/_test/seed/empty')->assertServerError();
    } finally {
        $connection->setDatabaseName($original);
    }

    expect(User::query()->count())->toBe(1);
})->group('TG-TST-05');

test('saat dondurulur, ileri alınır ve sonraki isteklerde uygulanır', function (): void {
    Route::get('/_saat-deneme', fn (): string => Carbon::now()->toIso8601String());

    $this->postJson('/_test/saat', ['an' => '2026-11-25T09:00:00+03:00'])
        ->assertOk()
        ->assertJson(['simdi' => '2026-11-25T06:00:00+00:00', 'donmus' => true]);

    expect($this->get('/_saat-deneme')->getContent())->toBe('2026-11-25T06:00:00+00:00');
    Carbon::setTestNow();

    $this->postJson('/_test/saat', ['ileri' => 60])->assertOk()->assertJson(['simdi' => '2026-11-25T06:01:00+00:00']);
    expect($this->get('/_saat-deneme')->getContent())->toBe('2026-11-25T06:01:00+00:00');
    Carbon::setTestNow();

    $this->postJson('/_test/saat', ['sifirla' => true])->assertOk()->assertJson(['donmus' => false, 'fark' => 0]);
    expect(Cache::get(ApplyTestingState::CLOCK_KEY))->toBeNull();
})->group('TG-TST-05');

test('donmamış saat ileri alınınca gerçek saate göre kayar', function (): void {
    Carbon::setTestNow('2026-11-24 12:00:00');
    Route::get('/_saat-deneme', fn (): string => Carbon::now()->toIso8601String());

    $this->postJson('/_test/saat', ['ileri' => 3600])->assertOk()->assertJson(['donmus' => false, 'fark' => 3600]);

    expect($this->get('/_saat-deneme')->getContent())->toBe('2026-11-24T13:00:00+00:00');
})->group('TG-TST-05');

test('saat uç noktası geçersiz girdiyi reddeder', function (array $body): void {
    $this->postJson('/_test/saat', $body)->assertUnprocessable();
})->with([
    'boş' => [[]],
    'tarih değil' => [['an' => 'yarın sabah']],
    'sayı değil' => [['ileri' => '60']],
])->group('TG-TST-05');

test('test saati ara katmanı test dışı ortamda hiçbir şey yapmaz', function (): void {
    Cache::forever(ApplyTestingState::CLOCK_KEY, ['frozen' => 0, 'offset' => 0]);
    app()->detectEnvironment(fn (): string => 'production');
    Route::get('/_saat-deneme', fn (): string => (string) Carbon::now()->year);

    expect((int) $this->get('/_saat-deneme')->getContent())->toBeGreaterThan(2000);
})->group('TG-TST-05');
