<?php

declare(strict_types=1);

use App\Support\Csp\CspNonce;
use App\Support\PageCache\PageCache;
use Illuminate\Contracts\Routing\ResponseFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Models\TestArticle;

beforeEach(function (): void {
    Route::middleware('site')->group(function (): void {
        Route::get('/_sayfa', fn (): ResponseFactory|\Illuminate\Http\Response => response(
            '<html><script nonce="'.csp_nonce().'"></script><p>'.Str::uuid().'</p></html>',
        ));
        Route::get('/_form', fn (): Response => PageCache::markUncacheable(response('<form></form>')));
        Route::get('/_json', fn () => response()->json(['a' => 1]));
        Route::get('/_cerez', fn () => response('<p>çerez</p>')->cookie('tercih', '1'));
        Route::get('/_yok', fn () => abort(404));
        Route::get('/_makaleler', fn (): ResponseFactory|\Illuminate\Http\Response => response(
            '<ul>'.TestArticle::query()->visible()->orderBy('id')->get()->map(fn (TestArticle $a): string => '<li>'.e($a->title).'</li>')->implode('').'</ul>',
        ));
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

test('sayfa üretilirken sürüm artarsa eski içerik yeni sürüme yazılmaz', function (): void {
    $content = 'ESKİ';

    Route::middleware('site')->get('/_yarisma', function () use (&$content): ResponseFactory|Illuminate\Http\Response {
        $html = '<p>'.$content.'</p>'; // sayfa eski veriyle üretildi
        $content = 'YENİ';
        PageCache::bump();             // bu sırada editör yayınladı

        return response($html);
    });

    $this->get('/_yarisma')->assertHeader('X-Page-Cache', 'MISS')->assertSee('ESKİ');
    $content = 'YENİ';

    $this->get('/_yarisma')->assertHeader('X-Page-Cache', 'MISS');
})->group('TG-APP-24');

test('zamanlanmış makale saati gelince önbellekli sayfada cron olmadan görünür', function (): void {
    $this->travelTo(Carbon::parse('2026-11-23 10:00:00', 'UTC'));
    TestArticle::query()->create(['title' => 'Zamanlanmış'])->schedule(Carbon::parse('2026-11-24 09:00:00', 'UTC'));

    $this->get('/_makaleler')->assertHeader('X-Page-Cache', 'MISS')->assertDontSee('Zamanlanmış');
    $this->get('/_makaleler')->assertHeader('X-Page-Cache', 'HIT');

    $this->travelTo(Carbon::parse('2026-11-24 08:59:59', 'UTC'));
    $this->get('/_makaleler')->assertHeader('X-Page-Cache', 'HIT')->assertDontSee('Zamanlanmış');

    $this->travelTo(Carbon::parse('2026-11-24 09:00:01', 'UTC'));
    $this->get('/_makaleler')->assertHeader('X-Page-Cache', 'MISS')->assertSee('Zamanlanmış');
    $this->get('/_makaleler')->assertHeader('X-Page-Cache', 'HIT')->assertSee('Zamanlanmış');

    expect(app(PageCache::class)->scheduledTimes())->toBe([]);
})->group('TG-APP-24', 'TG-APP-02', 'TG-DB-04');

test('birden çok zamanlanmış an sırayla işlenir; geçmiş an kaydedilmez', function (): void {
    $this->travelTo(Carbon::parse('2026-11-23 10:00:00', 'UTC'));
    $cache = app(PageCache::class);

    $cache->invalidateAt(Carbon::parse('2026-11-25 09:00:00', 'UTC'));
    $cache->invalidateAt(Carbon::parse('2026-11-24 09:00:00', 'UTC'));
    $cache->invalidateAt(Carbon::parse('2026-11-24 09:00:00', 'UTC'));
    $cache->invalidateAt(Carbon::parse('2026-11-23 09:00:00', 'UTC'));

    expect($cache->scheduledTimes())->toBe([
        Carbon::parse('2026-11-24 09:00:00', 'UTC')->getTimestamp(),
        Carbon::parse('2026-11-25 09:00:00', 'UTC')->getTimestamp(),
    ])->and($cache->version())->toBe(1);

    $this->travelTo(Carbon::parse('2026-11-24 09:00:00', 'UTC'));
    expect($cache->version())->toBe(2)->and($cache->version())->toBe(2)
        ->and($cache->scheduledTimes())->toHaveCount(1);

    $this->travelTo(Carbon::parse('2026-11-26 00:00:00', 'UTC'));
    expect($cache->version())->toBe(3)->and($cache->scheduledTimes())->toBe([]);
})->group('TG-APP-24', 'TG-APP-02');
