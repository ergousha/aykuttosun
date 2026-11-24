<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Route;

/*
| CSRF (TG-SEC-07). Laravel testlerde CSRF denetimini atlar (runningUnitTests); burada ara katman bu
| atlamayı kapatan bir alt sınıfla değiştirilir ki gerçek davranış sınansın.
*/
beforeEach(function (): void {
    $this->app->bind(PreventRequestForgery::class, fn ($app): PreventRequestForgery => new class($app, $app['encrypter']) extends PreventRequestForgery
    {
        protected function runningUnitTests(): bool
        {
            return false;
        }
    });

    Route::middleware('web')->post('/_test/form', fn (): string => 'kaydedildi');
});

test('web grubundaki durum değiştiren istek CSRF belirteci olmadan reddedilir', function (): void {
    $this->post('/_test/form')->assertStatus(419);

    $this->withSession(['_token' => 'gecerli-belirtec'])
        ->post('/_test/form', ['_token' => 'gecerli-belirtec'])
        ->assertOk()->assertSee('kaydedildi');
})->group('TG-SEC-07');

test('panel çıkışı ve Livewire istekleri CSRF belirteci ister', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    $this->post('/panel/logout')->assertStatus(419);
    $this->postJson(app('livewire')->getUpdateUri(), ['components' => []])->assertStatus(419);
    $this->assertAuthenticated();
})->group('TG-SEC-07');

test('CSRF istisna listesi boştur', function (): void {
    expect(app(PreventRequestForgery::class)->getExcludedPaths())->toBe([]);
})->group('TG-SEC-07');
