<?php

declare(strict_types=1);

use App\Providers\SecurityServiceProvider;
use App\Support\PageCache\PageCache;

/*
| Arama hız sınırı (TG-SEC-10, docs/kararlar.md K-B1-10, K-CE-05, K-D3-07): "site" grubundaki önbelleklenebilir GET
| rotasında throttle önbellekten sunulan yanıta işlemez; arama sonuçları (sorgu dizeli istekler) ise tam sayfa
| önbelleğine hiç girmediği için sınır her aramada gerçekten uygulanır. Önbellekteki boş arama formu sınırı
| delmez ve 429 yanıtı Türkçedir, önbelleğe girmez.
*/

test('önbellek açıkken de her arama sınıra sayılır; 31. arama 429', function (): void {
    expect(app(PageCache::class)->enabled())->toBeTrue();

    // Boş form önbelleğe girer: ilk (MISS) istek sınıra sayılır, önbellekten sunulanlar (HIT) sayılmaz.
    $this->get('/arama')->assertOk()->assertHeader('X-Page-Cache', 'MISS');

    foreach (range(1, 5) as $ignored) {
        $this->get('/arama')->assertOk()->assertHeader('X-Page-Cache', 'HIT');
    }

    $limit = SecurityServiceProvider::RATE_LIMITS['arama'];

    foreach (range(1, $limit - 2) as $index) {
        $this->get('/arama?q=irfan'.$index)->assertOk()->assertHeaderMissing('X-Page-Cache');
    }

    $this->get('/arama?q=irfan')->assertOk();

    $blocked = $this->get('/arama?q=sabir')->assertStatus(429)
        ->assertHeader('Retry-After')
        ->assertHeaderMissing('X-Page-Cache')
        ->assertSee('Çok fazla istek')
        ->assertSee('Lütfen biraz bekleyip yeniden deneyin.');

    expect($blocked->headers->get('Content-Security-Policy'))->toContain("'nonce-")->not->toContain('unsafe-inline');

    // Sorgu dizesinin biçimi (boş, dizi, büyük harf ad) sınırı atlatmaz.
    $this->get('/arama?q=')->assertStatus(429);
    $this->get('/arama?q[]=irfan')->assertStatus(429);
    $this->get('/arama?Q=irfan')->assertStatus(429);
})->group('TG-SEC-10', 'TG-APP-24');

test('sınır IP başınadır ve bir dakika sonra kalkar', function (): void {
    $limit = SecurityServiceProvider::RATE_LIMITS['arama'];

    foreach (range(1, $limit) as $ignored) {
        $this->get('/arama?q=irfan', ['REMOTE_ADDR' => '203.0.113.10']);
    }

    $this->get('/arama?q=irfan', ['REMOTE_ADDR' => '203.0.113.10'])->assertStatus(429);
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.11'])->get('/arama?q=irfan')->assertOk();

    $this->travel(61)->seconds();
    $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.10'])->get('/arama?q=irfan')->assertOk();
})->group('TG-SEC-10');

test('429 yanıtı önbelleğe yazılmaz; önbellekteki form sunulmaya devam eder; sınır kalkınca sonuçlar gelir', function (): void {
    $this->get('/arama')->assertHeader('X-Page-Cache', 'MISS');

    foreach (range(1, SecurityServiceProvider::RATE_LIMITS['arama']) as $ignored) {
        $this->get('/arama?q=irfan');
    }

    $this->get('/arama')->assertOk()->assertHeader('X-Page-Cache', 'HIT');
    $this->get('/arama?q=irfan')->assertStatus(429);
    $this->get('/arama?q=irfan')->assertStatus(429);

    $this->travel(61)->seconds();

    $this->get('/arama?q=irfan')->assertOk()->assertSee('data-test="arama-formu"', false)->assertHeader('Cache-Control', 'no-store, private');
})->group('TG-SEC-10');
