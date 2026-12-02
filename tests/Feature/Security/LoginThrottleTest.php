<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Filament\Auth\Login;
use App\Models\AuditLog;
use App\Models\LoginAttempt;
use App\Models\User;
use App\Support\Auth\LoginReservation;
use App\Support\Auth\LoginThrottle;
use Filament\Facades\Filament;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;

const LOCKOUT_1_MIN = 'Çok fazla hatalı deneme. 1 dakika sonra tekrar deneyin.';

beforeEach(function (): void {
    Filament::setCurrentPanel(Filament::getPanel('panel'));
});

function attemptLogin(string $email, string $password): Testable
{
    return Livewire::test(Login::class)
        ->fillForm(['email' => $email, 'password' => $password])
        ->call('authenticate');
}

function loginError(Testable $component): ?string
{
    return $component->errors()->first('data.email') ?: null;
}

test('5 hatalı denemeden sonra 1 dk bekleme; bekleme süresince doğru parola da reddedilir', function (): void {
    $editor = User::factory()->editor()->create(['email' => 'editor@ornek.test', 'password' => 'dogru-parola-12345']);

    foreach (range(1, 4) as $attempt) {
        expect(loginError(attemptLogin('editor@ornek.test', 'yanlis-parola')))->toBe(__('filament-panels::auth/pages/login.messages.failed'));
    }

    expect(loginError(attemptLogin('editor@ornek.test', 'yanlis-parola')))->toBe(LOCKOUT_1_MIN)
        ->and(loginError(attemptLogin('editor@ornek.test', 'dogru-parola-12345')))->toBe(LOCKOUT_1_MIN);

    $this->assertGuest();

    // Bekleme dolunca giriş açılır ve hesap sayacı silinir.
    $this->travel(61)->seconds();
    attemptLogin('editor@ornek.test', 'dogru-parola-12345')->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($editor);
    expect(LoginAttempt::query()->where('scope', LoginAttempt::SCOPE_ACCOUNT)->count())->toBe(0);
})->group('TG-SEC-02');

test('ileti hesabın var olup olmadığını belli etmez', function (): void {
    User::factory()->editor()->create(['email' => 'var@ornek.test', 'password' => 'dogru-parola-12345']);

    $existing = loginError(attemptLogin('var@ornek.test', 'yanlis-parola'));
    $unknown = loginError(attemptLogin('yok@ornek.test', 'yanlis-parola'));

    expect($existing)->toBe($unknown)->toBe('Bu kimlik bilgileri kayıtlarımızla eşleşmiyor.');

    foreach (range(2, 4) as $attempt) {
        attemptLogin('yok@ornek.test', 'yanlis-parola');
    }

    expect(loginError(attemptLogin('yok@ornek.test', 'yanlis-parola')))->toBe(LOCKOUT_1_MIN);
})->group('TG-SEC-02');

test('IP sayacı farklı hesaplara yapılan denemeleri de sayar', function (): void {
    $throttle = app(LoginThrottle::class);

    foreach (range(1, 5) as $i) {
        $locked = $throttle->recordFailure("hesap{$i}@ornek.test", '203.0.113.7');
    }

    expect($locked)->toBe(60)
        ->and($throttle->lockedFor('yeni@ornek.test', '203.0.113.7'))->toBe(60)
        ->and($throttle->lockedFor('yeni@ornek.test', '198.51.100.1'))->toBe(0)
        ->and($throttle->lockedFor('hesap1@ornek.test', '198.51.100.1'))->toBe(0);
})->group('TG-SEC-02');

test('bekleme kademeli uzar: 1, 5, 15, 60 dk; bekleme sırasındaki denemeler sayılmaz', function (): void {
    $throttle = app(LoginThrottle::class);
    $durations = [];

    foreach ([1, 5, 15, 60, 60] as $stage) {
        foreach (range(1, 5) as $attempt) {
            $seconds = $throttle->recordFailure('kademe@ornek.test', '192.0.2.1');
        }

        $durations[] = $seconds;
        expect($throttle->recordFailure('kademe@ornek.test', '192.0.2.1'))->toBe(0);
        $this->travel($seconds + 1)->seconds();
    }

    expect($durations)->toBe([60, 300, 900, 3600, 3600]);
})->group('TG-SEC-02');

test('son hatalı denemeden 24 saat sonra sayaç sıfırlanır; anahtarlar özetlenir', function (): void {
    $throttle = app(LoginThrottle::class);

    foreach (range(1, 4) as $attempt) {
        $throttle->recordFailure('sifir@ornek.test', '192.0.2.9');
    }

    $this->travel(25)->hours();

    expect($throttle->recordFailure('sifir@ornek.test', '192.0.2.9'))->toBe(0)
        ->and(LoginAttempt::query()->pluck('failures')->all())->toBe([1, 1])
        ->and(LoginAttempt::query()->pluck('key')->implode(' '))
        ->not->toContain('sifir')
        ->not->toContain('192.0.2.9');

    $this->travel(25)->hours();
    expect($throttle->prune())->toBe(2);
})->group('TG-SEC-02');

test('başarısız giriş ve bekleme sırasındaki deneme denetim kaydına yazılır', function (): void {
    $editor = User::factory()->editor()->create(['email' => 'denetim@ornek.test', 'password' => 'dogru-parola-12345']);

    attemptLogin('denetim@ornek.test', 'yanlis-parola');
    attemptLogin('kayitsiz@ornek.test', 'yanlis-parola');

    foreach (range(1, 4) as $attempt) {
        attemptLogin('denetim@ornek.test', 'yanlis-parola');
    }

    $logs = AuditLog::query()->where('action', AuditAction::LoginFailed)->orderBy('id')->get();

    expect($logs)->toHaveCount(6)
        ->and($logs->first()?->user_id)->toBe($editor->id)
        ->and($logs->first()?->summary)->toBe(['reason' => 'invalid_credentials'])
        ->and($logs[1]->user_id)->toBeNull()
        ->and($logs[1]->summary)->toBe(['reason' => 'unknown_account'])
        ->and($logs->last()?->summary)->toBe(['reason' => 'locked'])
        ->and(json_encode($logs->pluck('summary')))->not->toContain('kayitsiz');
})->group('TG-SEC-02', 'TG-SEC-06');

test('hesap sayacı çözümlenen kullanıcıya bağlıdır: aksanlı adres varyantı beklemeyi aşamaz', function (): void {
    // Kalan süre saniye olarak karşılaştırılır; yük altında araya saniye sınırı girmesin (TG-TST-09).
    $this->freezeTime();
    $throttle = app(LoginThrottle::class);
    User::factory()->editor()->create(['email' => 'editor@ornek.test', 'password' => 'dogru-parola-12345']);

    // Her deneme farklı IP'den: yalnızca hesap boyutu beklemeyi başlatır.
    foreach (range(1, 5) as $i) {
        $seconds = $throttle->recordFailure('editor@ornek.test', "198.51.100.{$i}");
    }

    expect($seconds)->toBe(60);

    foreach (['édítor@ornek.test', 'editör@ornek.test', 'EDITOR@ornek.tést', ' Editor@Ornek.Test '] as $variant) {
        expect($throttle->lockedFor($variant, '203.0.113.50'))->toBe(60)
            ->and($throttle->reserve($variant, '203.0.113.50')->isRejected())->toBeTrue();
    }

    // Uçtan uca: test isteğinin IP'si beklemede değil; doğru parola aksanlı adresle de reddedilir.
    expect(loginError(attemptLogin('édítor@ornek.test', 'dogru-parola-12345')))->toBe(LOCKOUT_1_MIN);
    $this->assertGuest();

    // Var olmayan hesapların varyantları da aynı sayacı paylaşır.
    expect($throttle->accountIdentity('yök@ornek.test'))->toBe($throttle->accountIdentity('YOK@ornek.test'));
})->group('TG-SEC-02', 'TG-TST-10');

test('deneme parola denetiminden önce sayılır: yanıtı beklenen eşzamanlı denemeler beklemeyi aşamaz', function (): void {
    $this->freezeTime();
    $throttle = app(LoginThrottle::class);

    // Beş istek aynı anda geldi; hiçbiri henüz parola denetimini bitirmedi.
    $reservations = array_map(
        fn (int $i) => $throttle->reserve('hedef@ornek.test', "192.0.2.{$i}"),
        range(1, 5),
    );

    expect(array_map(fn (LoginReservation $reservation): bool => $reservation->isRejected(), $reservations))->each->toBeFalse()
        ->and($reservations[4]->lockoutSeconds)->toBe(60)
        ->and($throttle->reserve('hedef@ornek.test', '192.0.2.99')->lockedFor)->toBe(60);

    // Bekleme sırasındaki deneme sayılmaz.
    $account = LoginAttempt::query()->where('scope', LoginAttempt::SCOPE_ACCOUNT)->sole();
    expect($account->failures)->toBe(5);
})->group('TG-SEC-02', 'TG-TST-10');

test('doğru parola sayılan denemeyi geri alır; bu denemenin başlattığı IP beklemesi de kalkar', function (): void {
    $editor = User::factory()->editor()->create(['email' => 'geri@ornek.test', 'password' => 'dogru-parola-12345']);
    $throttle = app(LoginThrottle::class);

    // Test isteğinin IP'si (127.0.0.1) dört hatalı deneme yapmış; beşinci deneme eşiktedir.
    foreach (range(1, 4) as $i) {
        $throttle->recordFailure("baska{$i}@ornek.test", '127.0.0.1');
    }

    attemptLogin('geri@ornek.test', 'dogru-parola-12345')->assertHasNoFormErrors();

    $this->assertAuthenticatedAs($editor);
    expect($throttle->lockedFor('yeni@ornek.test', '127.0.0.1'))->toBe(0)
        ->and(LoginAttempt::query()->where('scope', LoginAttempt::SCOPE_IP)->sole()->failures)->toBe(4)
        ->and(LoginAttempt::query()->where('scope', LoginAttempt::SCOPE_ACCOUNT)->where('failures', '>', 0)->count())->toBe(4);
})->group('TG-SEC-02', 'TG-TST-10');

test('ilk denemeler için eksik sayaç satırları kilitlenmeden oluşturulur', function (): void {
    $throttle = app(LoginThrottle::class);

    $first = $throttle->reserve('ilk@ornek.test', '192.0.2.200');
    $throttle->release($first);
    $second = $throttle->reserve('ilk@ornek.test', '192.0.2.200');

    expect(LoginAttempt::query()->count())->toBe(2)
        ->and(LoginAttempt::query()->pluck('failures')->all())->toBe([1, 1])
        ->and($second->counted)->toHaveCount(2);
})->group('TG-SEC-02', 'TG-TST-10');

test('giriş formunda "beni hatırla" yoktur (12 saatlik hareketsizlik sınırı aşılmaz)', function (): void {
    $this->get('/panel/login')->assertOk()->assertDontSee('Beni hatırla');

    Livewire::test(Login::class)->assertFormFieldDoesNotExist('remember');
})->group('TG-SEC-04');

test('giriş formu senaryoların anlaştığı data-test adlarını taşır', function (): void {
    $html = (string) $this->get('/panel/login')->assertOk()->getContent();

    // tests/senaryolar/README.md "Anlaşılan data-test adları"; tests/senaryolar/adimlar/kimlik.js.
    expect($html)->toMatch('/<input[^>]*data-test="giris-eposta"/')
        ->toMatch('/<input[^>]*data-test="giris-parola"/')
        ->toMatch('/<button[^>]*data-test="giris-gonder"/');
})->group('TG-TST-04');
