<?php

declare(strict_types=1);

use App\Support\Csp\CspNonce;
use App\Support\PageCache\PageCache;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

beforeEach(function (): void {
    Route::middleware('site')->group(function (): void {
        Route::get('/_sayfa', fn (): ResponseFactory|\Illuminate\Http\Response => response(
            '<html><script nonce="'.csp_nonce().'"></script><p>'.Str::uuid().'</p></html>',
        ));
        Route::get('/_form', fn (): Response => PageCache::markUncacheable(response('<form></form>')));
        Route::get('/_json', fn () => response()->json(['a' => 1]));
        Route::get('/_cerez', fn () => response('<p>çerez</p>')->cookie('tercih', '1'));
        Route::get('/_yok', fn () => abort(404));
    });
});

function pageMarker(string $html): string
{
    preg_match('/<p>([0-9a-f-]{36})<\/p>/', $html, $match);

    return $match[1] ?? '';
}

test('ziyaretçi sayfası ilk istekte üretilir, sonra önbellekten sunulur', function (): void {
    $first = $this->get('/_sayfa')->assertOk()->assertHeader('X-Page-Cache', 'MISS');
    $second = $this->get('/_sayfa')->assertOk()->assertHeader('X-Page-Cache', 'HIT');

    expect(pageMarker((string) $second->getContent()))->toBe(pageMarker((string) $first->getContent()))
        ->and(pageMarker((string) $first->getContent()))->not->toBe('')
        ->and($second->headers->get('Content-Type'))->toStartWith('text/html');
})->group('TG-APP-24');

test('önbellekten sunulan sayfa o isteğin taze nonce değerini taşır', function (): void {
    $first = $this->get('/_sayfa');
    app()->forgetScopedInstances();
    $second = $this->get('/_sayfa')->assertHeader('X-Page-Cache', 'HIT');

    preg_match('/nonce="([^"]+)"/', (string) $first->getContent(), $a);
    preg_match('/nonce="([^"]+)"/', (string) $second->getContent(), $b);

    expect($a[1])->not->toBe($b[1])
        ->and($b[1])->toBe(app(CspNonce::class)->value())
        ->and((string) $second->getContent())->not->toContain(CspNonce::PLACEHOLDER);
})->group('TG-APP-24');

test('içerik kaydedilince sürüm artar ve sayfa yeniden üretilir', function (): void {
    $this->get('/_sayfa');
    $this->get('/_sayfa')->assertHeader('X-Page-Cache', 'HIT');

    PageCache::bump();

    $this->get('/_sayfa')->assertHeader('X-Page-Cache', 'MISS');
    $this->get('/_sayfa')->assertHeader('X-Page-Cache', 'HIT');
})->group('TG-APP-24');

test('sorgu dizesi, oturum çerezi ve yetki başlığı önbelleği atlar', function (): void {
    $this->get('/_sayfa');

    $this->get('/_sayfa?q=1')->assertHeaderMissing('X-Page-Cache');
    $this->withCookie(config('session.cookie'), 'x')->get('/_sayfa')->assertHeaderMissing('X-Page-Cache');
    $this->withHeader('Authorization', 'Bearer x')->get('/_sayfa')->assertHeaderMissing('X-Page-Cache');
})->group('TG-APP-24');

test('form, JSON, çerez yazan ve 200 olmayan yanıtlar saklanmaz', function (string $uri): void {
    $this->get($uri);

    expect($this->get($uri)->headers->get('X-Page-Cache'))->not->toBe('HIT');
})->with(['/_form', '/_json', '/_cerez', '/_yok'])->group('TG-APP-24');

test('POST istekleri önbelleğe karışmaz', function (): void {
    Route::middleware('site')->post('/_gonder', fn (): ResponseFactory|\Illuminate\Http\Response => response('<p>ok</p>'));

    $this->post('/_gonder')->assertOk()->assertHeaderMissing('X-Page-Cache');
})->group('TG-APP-24');

test('önbellek kapatılabilir', function (): void {
    config(['page-cache.enabled' => false]);

    $this->get('/_sayfa')->assertHeaderMissing('X-Page-Cache');
    $this->get('/_sayfa')->assertHeaderMissing('X-Page-Cache');
})->group('TG-APP-24');

test('site grubu oturum başlatmaz ve çerez yazmaz', function (): void {
    $response = $this->get('/_sayfa');

    expect($response->headers->getCookies())->toBe([]);
})->group('TG-SEC-07');

test('sürüm kayıtlı değilse 1 kabul edilir ve artırılır', function (): void {
    $cache = app(PageCache::class);

    expect($cache->version())->toBe(1);

    $cache->invalidate();

    expect($cache->version())->toBe(2);
})->group('TG-APP-24');

test('nonce istek başına sabittir ve CSP değer biçimindedir', function (): void {
    $nonce = app(CspNonce::class);

    expect($nonce->value())->toBe((string) $nonce)
        ->and($nonce->value())->toMatch('/^[A-Za-z0-9_-]{24}$/')
        ->and(csp_nonce())->toBe($nonce->value());

    app()->forgetScopedInstances();

    expect(csp_nonce())->not->toBe($nonce->value());
});
