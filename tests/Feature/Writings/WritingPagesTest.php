<?php

declare(strict_types=1);

use App\Domain\Blocks\TableOfContents;
use App\Domain\Blocks\TocEntry;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PreviewUrl;
use App\Domain\Writings\WritingOrder;
use App\Models\Article;
use App\Models\Essay;
use App\Models\Poem;
use App\Models\Writing;
use App\Support\PageCache\PageCache;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Support\Media\CreatesMedia;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    Carbon::setTestNow('2026-11-24 12:00:00');
});

/**
 * @param  class-string<Writing>  $class
 * @param  array<string, mixed>  $attributes
 */
function publishedWriting(array $attributes = [], string $class = Article::class): Writing
{
    return $class::query()->create([
        'title' => 'Kalplerin Anahtarı: Şükür',
        'signed_at' => '2026-08-25',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
        'body' => [
            ['type' => 'paragraph', 'data' => ['text' => 'İnsan, sahip olmadıklarını düşündükçe fakirleşir; sahip olduklarını fark ettikçe zenginleşir.']],
            ['type' => 'paragraph', 'data' => ['text' => 'Gerçek zenginlik, nimeti vereni tanıyan bir kalptir.']],
        ],
        ...$attributes,
    ]);
}

function withAudio(Writing $writing): Writing
{
    $writing->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, attributes: ['duration' => 95]));

    return $writing;
}

/**
 * @return array<string, mixed>
 */
function jsonLdGraph(TestResponse $response): array
{
    preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', (string) $response->getContent(), $match);

    return json_decode($match[1] ?? '{}', true, 64, JSON_THROW_ON_ERROR)['@graph'] ?? [];
}

/**
 * Sayfanın etkileşimli öğelerinden data-test taşımayanlar (yazının kendi metni hariç; o BlockRenderer çıktısıdır).
 *
 * @return list<string>
 */
function interactiveWithoutDataTest(string $html): array
{
    $html = (string) preg_replace('#<div class="prose" data-test="yazi-metin">.*?</div>\s*(?=<p class="download-row"|<div class="pager"|</div>\s*</article>)#s', '', $html);
    preg_match_all('/<(a|button|input|select|textarea)\b[^>]*>/i', $html, $elements);

    return array_values(array_filter($elements[0], static fn (string $tag): bool => ! str_contains($tag, 'data-test=')));
}

test('liste eski sitenin satırlarını çizer: numara, başlık, tarih · kısa özet; görünmeyenler yok', function (): void {
    $sukur = publishedWriting();
    $gaflet = publishedWriting(['title' => 'Kalbin En Büyük Hastalığı: Gaflet', 'signed_at' => '2026-07-22']);
    publishedWriting(['title' => 'Taslak yazı', 'status' => ContentStatus::Draft, 'published_at' => null]);
    publishedWriting(['title' => 'Gelecek yazı', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    publishedWriting(['title' => 'Silinmiş yazı'])->delete();

    $response = $this->get('/makaleler')->assertOk();

    $response->assertSeeInOrder([
        'href="/yazilar" data-test="breadcrumb-link">Yazılar</a>',
        'Makaleler',
        '<h1>Makaleler</h1>',
        '<a class="row" href="/makale/kalplerin-anahtari-sukur" data-test="yazi-satiri"',
        '<span class="num">1</span>',
        'datetime="2026-08-25">25 Ağustos 2026</time>',
        'İnsan, sahip olmadıklarını düşündükçe fakirleşir; sahip olduklarını fark ettikçe…',
        '<a class="row" href="/makale/kalbin-en-buyuk-hastaligi-gaflet" data-test="yazi-satiri"',
        '<span class="num">2</span>',
        '22 Temmuz 2026',
    ], escape: false)
        ->assertDontSee('Taslak yazı')
        ->assertDontSee('Gelecek yazı')
        ->assertDontSee('Silinmiş yazı')
        ->assertSee('<title>Makaleler | Aykut Tosun</title>', escape: false)
        ->assertSee('<link rel="canonical" href="'.config('app.url').'/makaleler">', escape: false);

    $graph = jsonLdGraph($response);

    expect($graph[0]['@type'])->toBe('CollectionPage')
        ->and(array_column($graph[0]['mainEntity']['itemListElement'], 'url'))->toBe([
            config('app.url').$sukur->path(),
            config('app.url').$gaflet->path(),
        ])
        ->and($graph[1]['@type'])->toBe('BreadcrumbList');
});

test('tarihsiz deneme listesinde tarih yazılmaz; boş liste bilgi verir', function (): void {
    $this->get('/denemeler')->assertOk()->assertSee('Henüz deneme yayımlanmadı.')->assertDontSee('data-test="yazi-satiri"', escape: false);

    publishedWriting(['title' => 'Naz ve Niyaz', 'signed_at' => null], Essay::class);

    $this->get('/denemeler')->assertOk()
        ->assertSee('href="/deneme/naz-ve-niyaz"', escape: false)
        ->assertDontSee('<time', escape: false);
});

test('liste ve okuma sayfası türün sırasını izler; elle sıra ayarı siteye yansır', function (): void {
    $older = publishedWriting(['title' => 'Eski', 'signed_at' => '2026-01-01', 'sort_order' => 1]);
    $newer = publishedWriting(['title' => 'Yeni', 'signed_at' => '2026-06-01', 'sort_order' => 2]);

    $this->get('/makaleler')
        ->assertSee('data-test="yazi-siralama"', escape: false)
        ->assertSee('<option value="yeni" selected>Yeniden eskiye</option>', escape: false)
        ->assertDontSee('<option value="varsayilan"', escape: false)
        ->assertSeeInOrder(['>Yeni<', '>Eski<'], escape: false);
    $this->get($newer->path())->assertSee('href="/makale/eski"', escape: false)->assertSee('Sonraki →');

    Article::setListOrder(WritingOrder::Manual);

    $this->get('/makaleler')
        ->assertSee('<option value="varsayilan" selected>Varsayılan sıra</option>', escape: false)
        ->assertSeeInOrder(['>Eski<', '>Yeni<'], escape: false);

    publishedWriting(['title' => 'Deneme Bir', 'signed_at' => null], Essay::class);
    $this->get('/denemeler')
        ->assertSee('data-test="yazi-siralama"', escape: false)
        ->assertSee('<option value="varsayilan" selected>Varsayılan sıra</option>', escape: false);
    $this->get($older->path())
        ->assertSeeInOrder(['<a class="next" href="/makale/yeni" data-test="yazi-sonraki">', '<small>Sonraki →</small>', '<b>Yeni</b>'], escape: false)
        ->assertDontSee('data-test="yazi-onceki"', escape: false);
})->group('TG-APP-24');

test('okuma sayfası: başlık bandı, okuma araçları, dropcap, önceki/sonraki ve Article JSON-LD', function (): void {
    $previous = publishedWriting(['title' => 'Önceki Yazı', 'signed_at' => '2026-09-01']);
    $article = publishedWriting(['subtitle' => 'Nimetin farkına varmak']);
    $next = publishedWriting(['title' => 'Sonraki Yazı', 'signed_at' => '2026-08-01']);

    $response = $this->get('/makale/kalplerin-anahtari-sukur')->assertOk();

    $response->assertSeeInOrder([
        'href="/makaleler" data-test="breadcrumb-link">Makaleler</a>',
        '<h1>Kalplerin Anahtarı: Şükür</h1>',
        '<p>Makale · Aykut Tosun · 25 Ağustos 2026 · 1 dk okuma</p>',
        '<article class="reader" data-test="yazi-okuma">',
        'data-test="reader-tools"',
        '<div class="prose" data-test="yazi-metin">',
        '<p class="subtitle" data-test="yazi-alt-baslik">Nimetin farkına varmak</p>',
        '<p class="dropcap">İnsan, sahip olmadıklarını',
        '<p>Gerçek zenginlik',
        '<div class="pager" data-test="yazi-gecis">',
        '<a href="/makale/onceki-yazi" data-test="yazi-onceki">',
        '<small>← Önceki</small>',
        '<b>Önceki Yazı</b>',
        '<a class="next" href="/makale/sonraki-yazi" data-test="yazi-sonraki">',
        '<small>Sonraki →</small>',
        '<b>Sonraki Yazı</b>',
    ], escape: false)
        ->assertSee('<title>Kalplerin Anahtarı: Şükür – Makale | Aykut Tosun</title>', escape: false)
        ->assertSee('<meta property="og:type" content="article">', escape: false)
        ->assertSee('<link rel="canonical" href="'.config('app.url').'/makale/kalplerin-anahtari-sukur">', escape: false)
        ->assertSee('<meta name="description" content="İnsan, sahip olmadıklarını düşündükçe fakirleşir;', escape: false)
        ->assertDontSee('data-test="icindekiler"', escape: false);

    $graph = jsonLdGraph($response);

    expect($graph[0])->toMatchArray([
        '@type' => 'Article',
        'headline' => 'Kalplerin Anahtarı: Şükür',
        'alternativeHeadline' => 'Nimetin farkına varmak',
        'inLanguage' => 'tr-TR',
        'wordCount' => 17,
        'articleSection' => 'Makaleler',
        'datePublished' => '2026-08-25',
        'mainEntityOfPage' => config('app.url').'/makale/kalplerin-anahtari-sukur',
    ])
        ->and($graph[0]['author']['name'])->toBe('Aykut Tosun')
        ->and(array_column($graph[1]['itemListElement'], 'name'))->toBe(['Ana Sayfa', 'Makaleler', 'Kalplerin Anahtarı: Şükür'])
        ->and([$previous->id, $article->id, $next->id])->toHaveCount(3);
});

test('deneme okuma sayfası tarihsizdir; yayın tarihi JSON-LD\'de kullanılır', function (): void {
    publishedWriting(['title' => 'Tamamlanmak', 'signed_at' => null, 'published_at' => '2026-06-01 06:00:00'], Essay::class);

    $response = $this->get('/deneme/tamamlanmak')->assertOk()
        ->assertSee('<p>Deneme · Aykut Tosun · 1 dk okuma</p>', escape: false)
        ->assertSee('<a href="/denemeler" data-test="breadcrumb-link">Denemeler</a>', escape: false)
        ->assertSee('<title>Tamamlanmak – Deneme | Aykut Tosun</title>', escape: false);

    expect(jsonLdGraph($response)[0]['datePublished'])->toBe('2026-06-01');

    $this->get('/makale/tamamlanmak')->assertNotFound();
});

test('içindekiler en az iki bölüm başlığında sunucuda üretilir; çapalar metindeki başlık kimlikleriyle aynıdır', function (): void {
    $body = [
        ['type' => 'paragraph', 'data' => ['text' => 'Giriş paragrafı.']],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Tevbenin Kur’ânî Temelleri']],
        ['type' => 'paragraph', 'data' => ['text' => 'Metin.']],
        ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Alt başlık']],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Dipnot 1']],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Sonuç']],
    ];
    $article = publishedWriting(['body' => $body]);

    $response = $this->get($article->path())->assertOk();
    $ids = array_map(static fn (TocEntry $entry): string => $entry->id, TableOfContents::fromBlocks($body));

    expect($ids)->toHaveCount(3)
        ->and($ids[1])->toBe('bolum-dipnot-1')
        ->and($ids[2])->toBe('sonuc');

    $response->assertSeeInOrder([
        '<nav class="r-toc" aria-label="İçindekiler" data-test="icindekiler">',
        '<b>İçindekiler</b>',
        'data-goto="'.$ids[0].'"',
        'Tevbenin Kur’ânî Temelleri',
        'data-goto="'.$ids[1].'"',
        'data-goto="'.$ids[2].'"',
        '</nav>',
        '<div class="prose" data-test="yazi-metin">',
        '<h2 id="'.$ids[0].'">',
        '<h3>Alt başlık</h3>',
        '<h2 id="'.$ids[1].'">',
        '<h2 id="'.$ids[2].'">Sonuç</h2>',
    ], escape: false);

    $article->update(['body' => array_slice($body, 0, 4)]);

    $this->get($article->path())->assertOk()
        ->assertSee('<h2 id="'.$ids[0].'">', escape: false)
        ->assertDontSee('data-test="icindekiler"', escape: false)
        ->assertDontSee('data-goto=', escape: false);
})->group('TG-APP-12');

test('ses dosyası varsa okuma sayfasında oynatıcı ve listede gösterge; yoksa hiçbir oynatıcı işaretlemesi yok', function (): void {
    $silent = publishedWriting(['title' => 'Sessiz Yazı', 'signed_at' => '2026-01-01']);
    $voiced = withAudio(publishedWriting(['title' => 'Sesli Yazı', 'signed_at' => '2026-02-01']));

    $list = (string) $this->get('/makaleler')->assertOk()->getContent();
    $silentRow = (string) preg_replace('#^.*?href="/makale/sessiz-yazi"(.*?)</a>.*$#s', '$1', $list);
    $voicedRow = (string) preg_replace('#^.*?href="/makale/sesli-yazi"(.*?)</a>.*$#s', '$1', $list);

    expect($voicedRow)->toContain('data-test="sesli-dinle-simge"')
        ->and($silentRow)->not->toContain('sesli-dinle')
        ->and(substr_count($list, 'data-test="sesli-dinle-simge"'))->toBe(1);

    $this->get($voiced->path())->assertOk()
        ->assertSee('data-test="sesli-dinle"', escape: false)
        ->assertSee('<audio preload="none"', escape: false)
        ->assertSee('data-dinle-url="/i/dinle/makale/'.$voiced->id.'"', escape: false)
        ->assertSee('Oynat: Sesli Yazı');

    $html = (string) $this->get($silent->path())->assertOk()->getContent();

    expect($html)->not->toContain('data-test="sesli-dinle')
        ->and($html)->not->toContain('sesli-dinle')
        ->and($html)->not->toContain('<audio')
        ->and($html)->not->toContain('Sesli Dinle');
})->group('TG-APP-21');

test('PDF eklenmişse yazının sonunda "PDF olarak indir"; yoksa düğme yok', function (): void {
    $article = publishedWriting();

    $this->get($article->path())->assertOk()->assertDontSee('data-test="pdf-indir"', escape: false)->assertDontSee('PDF olarak indir');

    $article->syncMedia(MediaRole::Pdf, $pdf = CreatesMedia::make(MediaType::Pdf));

    $this->get($article->path())->assertOk()->assertSeeInOrder([
        '<div class="prose" data-test="yazi-metin">',
        '<p class="download-row">',
        'href="'.$pdf->url().'"',
        'data-test="pdf-indir"',
        'PDF olarak indir',
    ], escape: false);
});

test('taslak, vakti gelmemiş zamanlanmış, arşiv ve çöp kutusundaki yazı 404; bilinmeyen adres 404', function (): void {
    publishedWriting(['title' => 'Taslak', 'status' => ContentStatus::Draft, 'published_at' => null]);
    publishedWriting(['title' => 'Zamanlanmış', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addHour()]);
    publishedWriting(['title' => 'Arşiv', 'status' => ContentStatus::Archived]);
    publishedWriting(['title' => 'Silinen'])->delete();
    publishedWriting(['title' => 'Silinen Deneme'], Essay::class)->delete();

    foreach (['/makale/taslak', '/makale/zamanlanmis', '/makale/arsiv', '/makale/silinen', '/deneme/silinen-deneme', '/makale/yok', '/makale/Kalplerin', '/deneme/'.str_repeat('a', 3).'%20b'] as $path) {
        $this->get($path)->assertNotFound();
    }
})->group('TG-APP-02');

test('zamanlanmış yazı saati gelince önbellekli liste ve kendi sayfasında görünür', function (): void {
    publishedWriting(['title' => 'Bugünkü']);
    publishedWriting(['title' => 'Yarınki Yazı', 'signed_at' => '2026-11-25', 'status' => ContentStatus::Scheduled, 'published_at' => '2026-11-25 06:00:00']);

    $this->get('/makaleler')->assertOk()->assertHeader(PageCache::HEADER, 'MISS')->assertDontSee('Yarınki Yazı');
    $this->get('/makaleler')->assertHeader(PageCache::HEADER, 'HIT')->assertDontSee('Yarınki Yazı');
    $this->get('/makale/yarinki-yazi')->assertNotFound();

    Carbon::setTestNow('2026-11-25 06:00:01');

    $this->get('/makaleler')->assertOk()->assertHeader(PageCache::HEADER, 'MISS')->assertSee('Yarınki Yazı');
    $this->get('/makale/yarinki-yazi')->assertOk()->assertSee('<h1>Yarınki Yazı</h1>', escape: false);
})->group('TG-APP-02', 'TG-APP-24');

test('yazı kaydedilince önbellekli sayfalar anında yenilenir', function (): void {
    $article = publishedWriting();

    $this->get('/makaleler')->assertHeader(PageCache::HEADER, 'MISS');
    $this->get('/makaleler')->assertHeader(PageCache::HEADER, 'HIT');
    $this->get($article->path())->assertHeader(PageCache::HEADER, 'MISS');

    $article->update(['title' => 'Şükür Kapısı']);

    $this->get('/makaleler')->assertHeader(PageCache::HEADER, 'MISS')->assertSee('Şükür Kapısı');
    $this->get($article->path())->assertHeader(PageCache::HEADER, 'MISS')->assertSee('<h1>Şükür Kapısı</h1>', escape: false);
})->group('TG-APP-24');

test('sondaki eğik çizgili eski adresler 301 ile eğik çizgisiz adrese gider', function (string $from, string $to): void {
    publishedWriting();

    // Laravel'in test istemcisi sondaki eğik çizgiyi kırptığı için istek çekirdeğe doğrudan verilir.
    $response = app(Kernel::class)->handle(Request::create('http://localhost'.$from));

    expect($response->getStatusCode())->toBe(301)
        ->and($response->headers->get('Location'))->toBe($to);
})->with([
    ['/yazilar/', '/yazilar'],
    ['/makaleler/', '/makaleler'],
    ['/denemeler/', '/denemeler'],
    ['/makale/kalplerin-anahtari-sukur/', '/makale/kalplerin-anahtari-sukur'],
    ['/deneme/naz-ve-niyaz/', '/deneme/naz-ve-niyaz'],
]);

test('Yazılar sayfası makale, deneme ve şiir kartlarını görünür kayıt sayılarıyla gösterir', function (): void {
    publishedWriting();
    publishedWriting(['title' => 'İkinci']);
    publishedWriting(['title' => 'Taslak', 'status' => ContentStatus::Draft, 'published_at' => null]);
    publishedWriting(['title' => 'Deneme'], Essay::class);

    $response = $this->get('/yazilar')->assertOk()
        ->assertSeeInOrder([
            '<h1>Yazılar</h1>',
            '<p>Makaleler ve denemeler: kalbe, ahlâka ve tefekküre dair.</p>',
            '<div class="grid g4 card-grid" data-test="yazilar-kartlari">',
            '<a class="card" href="/makaleler" data-test="yazilar-makaleler">',
            '<p>2 makale · İhlâs, affetmek, doğruluk, şükür, gaflet</p>',
            '<div class="card-btns">',
            'data-test="yazilar-kart-oku"',
            '<a class="card" href="/denemeler" data-test="yazilar-denemeler">',
            '<p>1 deneme · Gönül yolculuğundan kısa tefekkürler</p>',
        ], escape: false)
        ->assertSee('<title>Yazılar: Makaleler, Denemeler, Şiirler ve Basında Yayımlananlar | Aykut Tosun</title>', escape: false)
        ->assertSee('<p>0 şiir · Şiirler, Nutuklar ve Hikmetler Divânı</p>', escape: false)
        ->assertSee('<p>0 çalışma · Dergi ve gazetelerde yayımlanan çalışmalar</p>', escape: false);

    $html = (string) $response->getContent();

    expect($html)
        ->toContain('class="btn btn-gold sm"')
        ->not->toContain('class="more"')
        ->and(substr_count($html, 'data-test="yazilar-kart-oku"'))->toBe(4)
        ->and(jsonLdGraph($response)[0]['@type'])->toBe('BreadcrumbList');
});

test('Yazılar sayfasındaki şiir kartı yalnızca görünür şiirleri sayar ve /siirler adresine gider', function (): void {
    Poem::query()->create(['title' => 'Görünen şiir', 'body' => 'mısra', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()]);
    Poem::query()->create(['title' => 'Taslak şiir', 'body' => 'mısra']);
    Poem::query()->create(['title' => 'Zamanlanmış şiir', 'body' => 'mısra', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    Poem::query()->create(['title' => 'Silinen şiir', 'body' => 'mısra', 'status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()])->delete();

    $this->get('/yazilar')->assertOk()->assertSee('<p>1 şiir · Şiirler, Nutuklar ve Hikmetler Divânı</p>', escape: false)
        ->assertSee('href="/siirler" data-test="yazilar-siirler"', escape: false);
    $this->get('/siirler')->assertOk();
});

test('imzalı önizleme taslak ve çöp kutusundaki yazıyı noindex ile açar; imzasız adres 403', function (string $class, string $type): void {
    $draft = publishedWriting(['title' => 'Önizlenen Taslak', 'status' => ContentStatus::Draft, 'published_at' => null], $class);
    $url = app(PreviewUrl::class)->generate($type, $draft->id);

    $this->get($url)->assertOk()
        ->assertSee('<h1>Önizlenen Taslak</h1>', escape: false)
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertHeader('X-Frame-Options', 'SAMEORIGIN');

    $draft->delete();
    $this->get($url)->assertOk();

    $this->get('/onizleme/'.$type.'/'.$draft->id)->assertForbidden();
    $this->get(app(PreviewUrl::class)->generate($type, 999999))->assertNotFound();
})->with([
    'makale' => [Article::class, 'makale'],
    'deneme' => [Essay::class, 'deneme'],
])->group('TG-APP-03');

test('liste sorgu sayısı yazı sayısından bağımsızdır (medya önceden yüklenir)', function (string $path, string $class): void {
    $count = static function () use ($path): int {
        app()->forgetScopedInstances();
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get($path)->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();
        app(PageCache::class)->bump();

        return $queries;
    };

    withAudio(publishedWriting(['title' => 'Bir'], $class));
    $count(); // ayarlar ve menüler önbelleğe girer
    $few = $count();

    foreach (['İki', 'Üç', 'Dört', 'Beş', 'Altı'] as $title) {
        withAudio(publishedWriting(['title' => $title], $class));
    }

    expect($count())->toBe($few);
})->with([
    'makaleler' => ['/makaleler', Article::class],
    'denemeler' => ['/denemeler', Essay::class],
]);

test('sayfalarda satır içi olay işleyicisi ve style özniteliği yok; betikler nonce taşır; etkileşimli öğeler data-test taşır', function (): void {
    $article = withAudio(publishedWriting(['body' => [
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Bir']],
        ['type' => 'paragraph', 'data' => ['text' => 'Metin[1]']],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'İki']],
        ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Dipnot']],
    ]]));
    $article->syncMedia(MediaRole::Pdf, CreatesMedia::make(MediaType::Pdf));
    publishedWriting(['title' => 'Diğer']);

    foreach (['/yazilar', '/makaleler', '/denemeler', $article->path()] as $path) {
        $html = (string) $this->get($path)->assertOk()->getContent();

        preg_match_all('/<script\b[^>]*>/i', $html, $scripts);

        foreach ($scripts[0] as $tag) {
            if (! str_contains($tag, ' src=')) {
                expect($tag)->toContain('nonce="'.csp_nonce().'"');
            }
        }

        expect($html)->not->toMatch('/\son[a-z]+\s*=/i')
            ->and($html)->not->toMatch('/<[^>]+\sstyle\s*=/i')
            ->and($html)->not->toContain('<style')
            ->and(interactiveWithoutDataTest($html))->toBe([], $path);
    }
})->group('TG-SEC-08', 'TG-TST-04');

test('yazılar sunucu sırası istemci veri öznitelikleriyle (aynı gün, tarihsiz ve eşit an bağ-bozucu dahil) birebir örtüşür', function (): void {
    publishedWriting(['title' => 'Tarihsiz Sabah', 'signed_at' => null, 'published_at' => '2026-05-10 08:00:00', 'sort_order' => 10]);
    publishedWriting(['title' => 'İmzalı Öğle', 'signed_at' => '2026-05-10', 'published_at' => '2026-05-10 12:00:00', 'sort_order' => 1]);
    publishedWriting(['title' => 'Aynı An Yeni ID', 'signed_at' => '2026-05-10', 'published_at' => '2026-05-10 12:00:00', 'sort_order' => 0]);
    publishedWriting(['title' => 'Yeni Gün', 'signed_at' => '2026-05-11', 'published_at' => '2026-05-01 09:00:00', 'sort_order' => 1]);

    $html = (string) $this->get('/makaleler')->assertOk()->getContent();
    preg_match_all('/<a\b[^>]*data-sira-oge\b[^>]*>/i', $html, $matches);

    $domMeta = array_map(static function (string $tag): array {
        $attr = static fn (string $name): int => preg_match('/data-sira-'.$name.'="(\d+)"/', $tag, $m) ? (int) $m[1] : 0;

        return ['gun' => $attr('gun'), 'tarih' => $attr('tarih'), 'id' => $attr('id')];
    }, $matches[0]);

    $domIds = array_column($domMeta, 'id');
    $clientSorted = $domMeta;
    usort($clientSorted, static fn (array $a, array $b): int => ($b['gun'] <=> $a['gun'])
        ?: ($b['tarih'] <=> $a['tarih'])
        ?: ($b['id'] <=> $a['id']));

    expect($domIds)->toHaveCount(4)
        ->and($domIds)->toBe(array_column($clientSorted, 'id'));
})->group('TG-APP-08');
