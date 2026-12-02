<?php

declare(strict_types=1);

use App\Filament\Auth\Login;
use App\Filament\Widgets\OverviewStats;
use App\Models\User;
use App\Support\Auth\SessionTerminator;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Livewire\Livewire;

/**
 * Veritabanı oturumu açar ve çerez değeri olarak kullanılacak oturum kimliğini döner.
 */
function databaseSessionFor(User $user): string
{
    config(['session.driver' => 'database']);
    freshSessionState();

    $session = app('session')->driver('database');
    $session->start();
    $session->put(auth()->guard('web')->getName(), $user->getKey());
    $session->save();

    return $session->getId();
}

/**
 * Testte uygulama istekler arasında yeniden kurulmaz: oturum deposu (session.store tekildir) ve guard'ın
 * bellekteki kullanıcısı bir sonraki isteğe taşınır. Gerçek sunucudaki gibi her istek temiz başlasın.
 */
function freshSessionState(): void
{
    app('session')->forgetDrivers();
    app()->forgetInstance('session.store');
    app('auth')->forgetGuards();
}

function panelRequestWithSession(string $id): TestResponse
{
    freshSessionState();

    try {
        return test()->withCookie(config('session.cookie'), $id)->get('/panel');
    } finally {
        freshSessionState();
    }
}

test('oturum çerezi Secure, HttpOnly, SameSite=Lax ve 12 saat (720 dk)', function (): void {
    $response = $this->get('/panel/login')->assertOk();
    $cookie = $response->getCookie(config('session.cookie'), decrypt: false);

    expect(config('session.lifetime'))->toBe(720)
        ->and(config('session.expire_on_close'))->toBeFalse()
        ->and($cookie?->isSecure())->toBeTrue()
        ->and($cookie?->isHttpOnly())->toBeTrue()
        ->and($cookie?->getSameSite())->toBe('lax')
        ->and($cookie?->getMaxAge())->toBe(720 * 60);
})->group('TG-SEC-04');

test('Secure varsayılanı yalnızca local ortamda kapalıdır', function (string $env, bool $secure): void {
    $original = $_SERVER['APP_ENV'] ?? null;
    $_SERVER['APP_ENV'] = $env;
    $_ENV['APP_ENV'] = $env;

    try {
        $config = require base_path('config/session.php');
    } finally {
        $_SERVER['APP_ENV'] = $original;
        $_ENV['APP_ENV'] = $original;
    }

    expect($config['secure'])->toBe($secure);
})->with([
    ['production', true],
    ['staging', true],
    ['testing', true],
    ['local', false],
])->group('TG-SEC-04');

test('girişte oturum kimliği yenilenir', function (): void {
    Filament::setCurrentPanel(Filament::getPanel('panel'));
    User::factory()->editor()->create(['email' => 'oturum@ornek.test', 'password' => 'dogru-parola-12345']);

    session()->start();
    $before = session()->getId();

    Livewire::test(Login::class)
        ->fillForm(['email' => 'oturum@ornek.test', 'password' => 'dogru-parola-12345'])
        ->call('authenticate')
        ->assertHasNoFormErrors();

    expect(session()->getId())->not->toBe($before);
    $this->assertAuthenticated();
})->group('TG-SEC-04');

test('12 saat (720 dk) hareketsizlikte oturum kapanır', function (): void {
    $user = User::factory()->editor()->create();
    $id = databaseSessionFor($user);

    panelRequestWithSession($id)->assertOk();

    $this->travel(719)->minutes();
    panelRequestWithSession($id)->assertOk();

    // Her istek süreyi yeniler; son istekten 721 dk sonra oturum geçersizdir.
    $this->travel(721)->minutes();
    panelRequestWithSession($id)->assertRedirect('/panel/login');
})->group('TG-SEC-04');

test('hesap devre dışı bırakılınca açık oturumları kapanır', function (): void {
    $user = User::factory()->editor()->create();
    $id = databaseSessionFor($user);

    panelRequestWithSession($id)->assertOk();

    $user->update(['is_active' => false]);

    expect(DB::table('sessions')->where('user_id', $user->id)->count())->toBe(0);
    panelRequestWithSession($id)->assertRedirect('/panel/login');
})->group('TG-SEC-04', 'TG-APP-01');

test('kullanıcı kendi parolasını değiştirince yalnızca diğer oturumları kapanır', function (): void {
    config(['session.driver' => 'database']);
    $user = User::factory()->editor()->create();

    DB::table('sessions')->insert([
        ['id' => 'bu-oturum', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
        ['id' => 'diger-cihaz', 'user_id' => $user->id, 'payload' => '', 'last_activity' => time()],
    ]);

    expect(app(SessionTerminator::class)->terminate($user, exceptSessionId: 'bu-oturum'))->toBe(1)
        ->and(DB::table('sessions')->pluck('id')->all())->toBe(['bu-oturum']);
})->group('TG-SEC-03', 'TG-SEC-04');

test('özet ekranı kendiliğinden yenilenmez (hareketsizlik sayacını sıfırlamaz)', function (): void {
    $widget = new OverviewStats;
    $polling = (fn (): ?string => $this->getPollingInterval())->call($widget);

    expect($polling)->toBeNull();
})->group('TG-SEC-04', 'TG-APP-05');
