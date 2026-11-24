<?php

declare(strict_types=1);

use App\Exceptions\OutboundRequestBlocked;
use App\Models\User;
use Illuminate\Contracts\Debug\ExceptionHandler;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * HIBP aralık yanıtı: SHA-1 özetinin ilk 5 karakteri sorgulanır, yanıtta kalan 35 karakter ve sayı döner.
 */
function pwnedRangeFor(string $password, int $count = 42): string
{
    $hash = strtoupper(sha1($password));

    return substr($hash, 5).':'.$count."\r\n0018A45C4D1DEF81644B54AB7F969B88D65:1";
}

function passwordErrors(string $password): array
{
    return Validator::make(['password' => $password], ['password' => Password::default()])->errors()->get('password');
}

test('parolalar Argon2id ile özetlenir', function (): void {
    $user = User::factory()->create(['password' => 'uzun-ve-guvenli-bir-parola']);

    expect(config('hashing.driver'))->toBe('argon2id')
        ->and(Hash::info($user->password)['algoName'])->toBe('argon2id')
        ->and(Hash::check('uzun-ve-guvenli-bir-parola', $user->password))->toBeTrue();
})->group('TG-SEC-01');

test('12 karakterden kısa parola reddedilir, Türkçe ileti', function (): void {
    Http::fake(['api.pwnedpasswords.com/*' => Http::response('')]);

    expect(passwordErrors('kisaParola1'))->toBe(['Parola en az 12 karakter olmalıdır.'])
        ->and(passwordErrors('yeterince-uzun-parola'))->toBe([]);
})->group('TG-SEC-01');

test('bilinen sızıntılardaki parola reddedilir; yalnızca özetin ilk 5 karakteri gönderilir', function (): void {
    Http::fake(['api.pwnedpasswords.com/range/*' => Http::response(pwnedRangeFor('sizdirilmis-parola-123'))]);

    expect(passwordErrors('sizdirilmis-parola-123'))
        ->toBe(['Bu parola bilinen bir veri sızıntısında yer alıyor. Lütfen başka bir parola seçin.']);

    Http::assertSent(fn (Request $request): bool => $request->url() === 'https://api.pwnedpasswords.com/range/'.substr(strtoupper(sha1('sizdirilmis-parola-123')), 0, 5)
        && ! str_contains($request->url(), 'sizdirilmis'));
})->group('TG-SEC-01');

test('sızıntı servisine ulaşılamazsa parola kabul edilir ve hata günlüğe yazılır', function (): void {
    Http::fake(['api.pwnedpasswords.com/*' => fn (): never => throw new ConnectionException('zaman aşımı')]);
    $reported = [];
    $this->app->make(ExceptionHandler::class)->reportable(function (Throwable $e) use (&$reported): void {
        $reported[] = $e::class;
    });

    expect(passwordErrors('servis-kapaliyken-parola'))->toBe([])
        ->and($reported)->toContain(ConnectionException::class);
})->group('TG-SEC-01');

test('giden istekler izin listesinden geçer; izinsiz adres Http::fake altında da engellenir', function (): void {
    Http::fake();

    expect(config('services.outbound_allowlist'))->toContain('api.pwnedpasswords.com')
        ->and(Http::get('https://api.pwnedpasswords.com/range/ABCDE')->successful())->toBeTrue()
        ->and(fn () => Http::get('https://attacker.test/veri'))->toThrow(OutboundRequestBlocked::class);

    Http::assertSentCount(1);
})->group('TG-SEC-01', 'TG-SEC-16');
