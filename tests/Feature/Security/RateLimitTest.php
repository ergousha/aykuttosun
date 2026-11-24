<?php

declare(strict_types=1);

use App\Filament\Auth\Login;
use App\Filament\Auth\RequestPasswordReset;
use App\Providers\SecurityServiceProvider;
use App\Support\Http\NamedRateLimit;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as FilamentNotification;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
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

test('rotaya "throttle:katilim" ile bağlanan sınır 429 döner', function (): void {
    Route::middleware(['web', 'throttle:katilim'])->post('/_test/katilim', fn (): string => 'tamam');

    foreach (range(1, 5) as $i) {
        $this->post('/_test/katilim')->assertOk();
    }

    $this->post('/_test/katilim')->assertStatus(429)->assertHeader('Retry-After');
})->group('TG-SEC-10');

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
