<?php

declare(strict_types=1);

use App\Domain\Content\ContentOrder;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Models\Saying;
use App\Support\PageCache\PageCache;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\DailyWisdom\WisdomFactory;
use Tests\Support\Media\CreatesMedia;

test('sözler sayfası varsayılan olarak yeniden eskiye, elle sıra aktifse sort_order ile listeler ve sıralama seçicisi sunar', function (): void {
    $older = WisdomFactory::saying('Eski söz.', ['sort_order' => 1, 'published_at' => Carbon::now()->subDays(2)]);
    $newer = WisdomFactory::saying('Yeni söz.', ['sort_order' => 2, 'published_at' => Carbon::now()->subDay()]);
    WisdomFactory::saying('Taslak söz.', ['status' => ContentStatus::Draft, 'published_at' => null]);
    WisdomFactory::saying('Yarın yayımlanacak söz.', ['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    WisdomFactory::saying('Silinmiş söz.')->delete();

    $html = (string) $this->get('/sozler')->assertOk()->getContent();

    expect($html)
        ->toContain('<title>Aykut Tosun Sözleri: Hikmetli ve Tasavvufî Sözler</title>')
        ->toContain('<h1>Sözler</h1>')
        ->toContain('<p>Aykut Tosun’dan hikmetli sözler</p>')
        ->toContain('<input class="search" id="sozSearch" type="search" placeholder="Sözlerde ara… (ör. aşk, dert, gönül)"')
        ->toContain('data-test="rastgele-soz"')
        ->toContain('data-test="soz-siralama"')
        ->toContain('<option value="yeni" selected>Yeniden eskiye</option>')
        ->toContain('<option value="eski">Eskiden yeniye</option>')
        ->not->toContain('<option value="varsayilan"')
        ->toContain('<div class="soz-grid" id="sozGrid" data-sira-liste>')
        ->toContain('data-sira-oge data-sira-varsayilan="0"')
        ->toContain('data-sira-id="'.$newer->id.'"')
        ->toContain('data-copy-text="Yeni söz." data-copy-signed')
        ->toContain('data-share-quote="Yeni söz."')
        ->toContain('data-soz-begen="'.$newer->id.'"')
        ->toContain('data-begen-url="/i/begen/soz/'.$newer->id.'"')
        ->toContain('data-test="soz-begen"')
        ->toContain('"@type":"Quotation","text":"Yeni söz."')
        ->toContain('2 hikmetli söz.')
        ->not->toContain('Taslak söz.')
        ->not->toContain('Yarın yayımlanacak söz.')
        ->not->toContain('Silinmiş söz.')
        ->not->toMatch('/\son[a-z]+\s*=/i')
        ->not->toMatch('/<[^>]+\sstyle\s*=/i')
        ->and(strpos($html, '<blockquote data-test="soz-metni">'.$newer->text))->toBeLessThan(strpos($html, '<blockquote data-test="soz-metni">'.$older->text))
        ->and(substr_count($html, 'data-test="soz-karti"'))->toBe(2);

    Saying::setListOrder(ContentOrder::Manual);
    $manualHtml = (string) $this->get('/sozler')->assertOk()->getContent();

    expect($manualHtml)
        ->toContain('<option value="varsayilan" selected>Varsayılan sıra</option>')
        ->and(strpos($manualHtml, '<blockquote data-test="soz-metni">'.$older->text))->toBeLessThan(strpos($manualHtml, '<blockquote data-test="soz-metni">'.$newer->text));
})->group('TG-APP-22', 'TG-SEC-08');

test('sözler sayfası ses dosyalarıyla birlikte sabit sayıda sorguyla çizilir (N+1 yok)', function (): void {
    Storage::fake('media', ['url' => '/media']);

    $count = function (): int {
        app(PageCache::class)->invalidate();
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get('/sozler')->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    foreach (range(1, 3) as $i) {
        WisdomFactory::saying('Sesli söz '.$i.'.')->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
    }

    $count(); // ısınma: ayarlar ve menüler ilk istekte önbelleğe alınır
    $few = $count();

    foreach (range(4, 20) as $i) {
        WisdomFactory::saying('Sesli söz '.$i.'.')->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
    }

    $many = $count();
    $html = (string) $this->get('/sozler')->getContent();

    expect($many)->toBe($few)
        ->and(substr_count($html, 'data-test="sesli-dinle"'))->toBe(20);
})->group('TG-APP-21', 'TG-APP-22');

test('söz yokken "Sonuç bulunamadı" görünür; varken gizlidir', function (): void {
    expect((string) $this->get('/sozler')->getContent())->toMatch('/data-test="soz-sonuc-yok"\s*>/');

    WisdomFactory::saying();
    app(PageCache::class)->invalidate();

    expect((string) $this->get('/sozler')->getContent())->toMatch('/data-test="soz-sonuc-yok"\s+hidden\s*>/');
});

test('sözler sayfası tam sayfa önbelleğine girer; söz kaydedilince, silinince ve geri yüklenince yenilenir', function (): void {
    $saying = WisdomFactory::saying('İlk hâl.');

    $this->get('/sozler')->assertHeader(PageCache::HEADER, 'MISS');
    $this->get('/sozler')->assertHeader(PageCache::HEADER, 'HIT');

    $saying->update(['text' => 'Düzeltilmiş hâl.']);
    $this->get('/sozler')->assertHeader(PageCache::HEADER, 'MISS')->assertSee('Düzeltilmiş hâl.');

    $saying->delete();
    $this->get('/sozler')->assertHeader(PageCache::HEADER, 'MISS')->assertDontSee('Düzeltilmiş hâl.');

    $saying->restore();
    $this->get('/sozler')->assertHeader(PageCache::HEADER, 'MISS')->assertSee('Düzeltilmiş hâl.');

    $this->get('/sozler')->assertHeader(PageCache::HEADER, 'HIT');
    Storage::fake('media', ['url' => '/media']);
    $saying->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
    $this->get('/sozler')->assertHeader(PageCache::HEADER, 'MISS')->assertSee('data-test="sesli-dinle"', false);
})->group('TG-APP-24');

test('eski /sozler/ adresi eğik çizgisiz adrese kalıcı yönlenir', function (): void {
    // Laravel'in test istemcisi sondaki eğik çizgiyi kırptığı için istek çekirdeğe doğrudan verilir.
    $response = app(Kernel::class)->handle(Request::create('http://localhost/sozler/'));

    expect($response->getStatusCode())->toBe(301)->and($response->headers->get('Location'))->toBe('/sozler');
})->group('TG-APP-20');

test('söz metni kaydedilirken temizlenir ve parmak izi normalleştirilmiş metinden üretilir', function (): void {
    $saying = Saying::query()->create(['text' => "  Niyet   kalbin\r\nkıblesidir.  "]);

    expect($saying->text)->toBe("Niyet kalbin\nkıblesidir.")
        ->and($saying->fingerprint)->toBe(hash('sha256', 'niyet kalbin kıblesidir'))
        ->and($saying->sort_order)->toBe(1)
        ->and($saying->slug)->toBe('niyet-kalbin-kiblesidir')
        ->and($saying->signedText())->toBe("“Niyet kalbin\nkıblesidir.” — Aykut Tosun")
        ->and(Saying::query()->create(['text' => 'İkinci.'])->sort_order)->toBe(2);
})->group('TG-APP-11');

test('sözler sunucu sırası istemci veri öznitelikleriyle (eşit tarih bağ-bozucu dahil) birebir örtüşür', function (): void {
    $sameDay = Carbon::parse('2026-10-01 12:00:00');
    WisdomFactory::saying('Söz 1 (düşük sira)', ['published_at' => $sameDay, 'sort_order' => 1]);
    WisdomFactory::saying('Söz 2 (yüksek sira)', ['published_at' => $sameDay, 'sort_order' => 5]);
    WisdomFactory::saying('Söz 3 (aynı gün ve sıra, yeni id)', ['published_at' => $sameDay, 'sort_order' => 5]);
    WisdomFactory::saying('Söz 4 (daha yeni tarih)', ['published_at' => Carbon::parse('2026-10-02 08:00:00'), 'sort_order' => 1]);

    $html = (string) $this->get('/sozler')->assertOk()->getContent();
    preg_match_all('/<figure\b[^>]*data-sira-oge\b[^>]*>/i', $html, $matches);

    $domMeta = array_map(static function (string $tag): array {
        $attr = static fn (string $name): int => preg_match('/data-sira-'.$name.'="(\d+)"/', $tag, $m) ? (int) $m[1] : 0;

        return ['tarih' => $attr('tarih'), 'sira' => $attr('sira'), 'id' => $attr('id')];
    }, $matches[0]);

    $domIds = array_column($domMeta, 'id');
    $clientSorted = $domMeta;
    usort($clientSorted, static fn (array $a, array $b): int => ($b['tarih'] <=> $a['tarih'])
        ?: ($b['sira'] <=> $a['sira'])
        ?: ($b['id'] <=> $a['id']));

    expect($domIds)->toHaveCount(4)
        ->and($domIds)->toBe(array_column($clientSorted, 'id'));
})->group('TG-APP-22');
