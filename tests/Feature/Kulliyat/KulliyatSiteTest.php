<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PreviewUrl;
use App\Models\Book;
use App\Support\PageCache\PageCache;
use Database\Seeders\Modules\SiteShellSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Kulliyat\KulliyatFixtures;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
    config(['page-cache.enabled' => false]);
    $this->seed(SiteShellSeeder::class);
});

function kulliyatPage(string $path): string
{
    return (string) test()->get($path)->assertOk()->getContent();
}

/**
 * @return list<string> içindekiler düğmelerinin [çapa, metin] çiftleri
 */
function kulliyatToc(string $html): array
{
    preg_match_all('/<button type="button" data-goto="([^"]+)"\s+data-test="icindekiler-bolum">([^<]*)<\/button>/', $html, $matches, PREG_SET_ORDER);

    return array_map(static fn (array $match): string => $match[1].'|'.html_entity_decode($match[2], ENT_QUOTES), $matches);
}

test('/kitaplar varsayılan olarak ilk görünür seriyi (İrfan Risaleleri) açar; sekmeler dinamik listelenir ve diğer seriler kendi yolunda görünür', function (): void {
    $series = KulliyatFixtures::series();
    $first = KulliyatFixtures::withMedia(KulliyatFixtures::book($series, ['title' => 'İnsan', 'subtitle' => 'Kendini Bilen']));
    KulliyatFixtures::withMedia(KulliyatFixtures::book($series, ['title' => 'Hakiki Tevhid', 'subtitle' => null]), pdf: false);
    KulliyatFixtures::book($series, ['title' => 'Taslak risale', 'status' => ContentStatus::Draft, 'published_at' => null]);
    KulliyatFixtures::series(['title' => 'İlmî ve Tasavvufî Eserler']);
    KulliyatFixtures::series(['title' => 'Gizli seri', 'status' => ContentStatus::Draft, 'published_at' => null]);

    $html = kulliyatPage('/kitaplar');

    expect($html)
        ->toContain('<title>Kitaplar: İrfan Risaleleri | Aykut Tosun</title>')
        ->toContain('content="Tefekkür Denizi İrfan Külliyatı – İrfan Risaleleri: İnsan, Hakiki Tevhid. Sitede okuyun veya PDF olarak indirin."')
        ->toContain('<h1>Kitaplar</h1>')
        ->toContain('<p>Tefekkür Denizi İrfan Külliyatı</p>')
        ->toContain('data-test="kulliyat-sekmeler"')
        ->toMatch('/<a href="\/kitaplar" class="on"\s+aria-current="page"\s+data-test="kulliyat-sekme-irfan-risaleleri">İrfan Risaleleri<\/a>/')
        ->toMatch('/<a href="\/kitaplar\/ilmi-ve-tasavvufi-eserler"(?:\s+class="")?\s+data-test="kulliyat-sekme-ilmi-ve-tasavvufi-eserler">İlmî ve Tasavvufî Eserler<\/a>/')
        ->toContain('<h2>İrfan Risaleleri</h2>')
        ->toContain('<div class="grid books">')
        ->toContain('alt="İrfan Risaleleri 1: İnsan"')
        ->toContain('<a class="book-t" href="/risale/insan" data-test="eser-basligi"><b>İnsan</b></a>')
        ->toContain('<small>Kendini Bilen</small>')
        ->toContain('<small>İrfan Risaleleri – 2</small>')
        ->toContain('"@type":"BookSeries","name":"İrfan Risaleleri","alternateName":"Tefekkür Denizi İrfan Külliyatı"')
        ->not->toContain('<h2>İlmî ve Tasavvufî Eserler</h2>')
        ->not->toContain('data-test="kulliyat-yakinda"')
        ->not->toContain('Taslak risale')
        ->not->toContain('Gizli seri')
        ->and(substr_count($html, 'data-test="eser-karti"'))->toBe(2)
        // PDF düğmesi yalnızca PDF'i olan eserde
        ->and(substr_count($html, 'data-test="pdf-indir"'))->toBe(1)
        ->and($html)->toContain('href="'.$first->firstMedia(MediaRole::Pdf)?->url().'"');

    $secondHtml = kulliyatPage('/kitaplar/ilmi-ve-tasavvufi-eserler');

    expect($secondHtml)
        ->toContain('<title>Kitaplar: İlmî ve Tasavvufî Eserler | Aykut Tosun</title>')
        ->toContain('<link rel="canonical" href="'.url('/kitaplar/ilmi-ve-tasavvufi-eserler').'">')
        ->toContain('<a href="/kitaplar" data-test="breadcrumb-link">Kitaplar</a>')
        ->toContain('data-test="kulliyat-sekmeler"')
        ->toMatch('/<a href="\/kitaplar"(?:\s+class="")?\s+data-test="kulliyat-sekme-irfan-risaleleri">İrfan Risaleleri<\/a>/')
        ->toMatch('/<a href="\/kitaplar\/ilmi-ve-tasavvufi-eserler" class="on"\s+aria-current="page"\s+data-test="kulliyat-sekme-ilmi-ve-tasavvufi-eserler">İlmî ve Tasavvufî Eserler<\/a>/')
        ->toContain('<h2>İlmî ve Tasavvufî Eserler</h2>')
        ->toContain('<p data-test="kulliyat-yakinda">Yakında…</p>')
        ->not->toContain('data-test="eser-karti"')
        ->not->toContain('<h2>İrfan Risaleleri</h2>');
})->group('TG-APP-21');

test('yalnızca tek görünür seri varsa sekme çubuğu gizlenir; ikincil seri kitaplı olduğunda yalnızca kendi kitaplarını listeler', function (): void {
    $irfan = KulliyatFixtures::series(['title' => 'İrfan Risaleleri', 'sort_order' => 1]);
    KulliyatFixtures::book($irfan, ['title' => 'İnsan']);

    $soloHtml = kulliyatPage('/kitaplar');

    expect($soloHtml)
        ->not->toContain('data-test="kulliyat-sekmeler"')
        ->toContain('<h2>İrfan Risaleleri</h2>')
        ->toContain('İnsan');

    $ilmi = KulliyatFixtures::series(['title' => 'İlmî ve Tasavvufî Eserler', 'description' => 'Şerhler ve incelemeler.', 'sort_order' => 2]);
    KulliyatFixtures::book($ilmi, ['title' => 'Mesnevî Şerhi', 'slug' => 'mesnevi-serhi']);

    $ilmiHtml = kulliyatPage('/kitaplar/ilmi-ve-tasavvufi-eserler');

    expect($ilmiHtml)
        ->toContain('data-test="kulliyat-sekmeler"')
        ->toContain('<h2>İlmî ve Tasavvufî Eserler</h2>')
        ->toContain('Şerhler ve incelemeler.')
        ->toContain('Mesnevî Şerhi')
        ->toContain('"@type":"BookSeries","name":"İlmî ve Tasavvufî Eserler"')
        ->not->toContain('data-test="kulliyat-yakinda"')
        ->not->toContain('href="/risale/insan"');
})->group('TG-APP-21');

test('varsayılan seri slug adresi /kitaplar yoluna 301 yönlendirir; gizli veya olmayan seri slug 404 döner', function (): void {
    KulliyatFixtures::series(['title' => 'İrfan Risaleleri', 'slug' => 'irfan-risaleleri', 'sort_order' => 1]);
    KulliyatFixtures::series(['title' => 'İlmî ve Tasavvufî Eserler', 'slug' => 'ilmi-ve-tasavvufi-eserler', 'sort_order' => 2]);
    KulliyatFixtures::series(['title' => 'Taslak Seri', 'slug' => 'taslak-seri', 'status' => ContentStatus::Draft, 'published_at' => null]);
    KulliyatFixtures::series(['title' => 'Yarınki Seri', 'slug' => 'yarinki-seri', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    KulliyatFixtures::series(['title' => 'Silinen Seri', 'slug' => 'silinen-seri'])->delete();

    $redirect = $this->get('/kitaplar/irfan-risaleleri');

    expect($redirect->getStatusCode())->toBe(301)
        ->and($redirect->headers->get('Location'))->toBe(url('/kitaplar'));

    foreach (['/kitaplar/taslak-seri', '/kitaplar/yarinki-seri', '/kitaplar/silinen-seri', '/kitaplar/olmayan-seri'] as $path) {
        $this->get($path)->assertNotFound();
    }

    $trailing = app(Kernel::class)->handle(Request::create('http://localhost/kitaplar/ilmi-ve-tasavvufi-eserler/'));

    expect($trailing->getStatusCode())->toBe(301)
        ->and($trailing->headers->get('Location'))->toBe('/kitaplar/ilmi-ve-tasavvufi-eserler');
})->group('TG-APP-02');

test('hiç seri yoksa sayfa boş kalmaz', function (): void {
    expect(kulliyatPage('/kitaplar'))->toContain('data-test="kulliyat-bos"')
        ->toContain('<title>Kitaplar | Aykut Tosun</title>');
});

test('okuyucu: içindekiler, kaynaklı alıntı, beyit, liste, imza, okuma süresi ve eski başlık biçimi', function (): void {
    $book = KulliyatFixtures::withMedia(KulliyatFixtures::book());

    $html = kulliyatPage('/risale/ihsan');

    expect($html)
        ->toContain('<title>İhsan: Allah&#039;ı Görüyormuşçasına Yaşamak – İrfan Risaleleri 1 | Aykut Tosun</title>')
        ->toContain('<meta property="og:type" content="book">')
        ->toContain('<a href="/kitaplar" data-test="breadcrumb-link">Kitaplar</a>')
        ->toContain('İrfan Risaleleri – 1')
        ->toContain('<article class="reader" data-test="risale-okuyucu">')
        ->toContain('<span class="eyebrow">Tefekkür Denizi İrfan Külliyatı · İrfan Risaleleri 1</span>')
        ->toContain('Aykut Tosun · 1 dk okuma')
        ->toContain('alt="İhsan kapak"')
        ->toContain('<nav class="r-toc" aria-label="İçindekiler" data-test="icindekiler">')
        ->toContain('<div class="prose risale" data-test="risale-metni"><h2 id="giris" class="r-h">Giriş</h2>')
        ->toContain('<blockquote class="r-q"><p>&quot;Allah&apos;a, O&apos;nu görüyormuşçasına kulluk etmendir.&quot;</p><cite>Buhârî, Îmân, 37</cite></blockquote>')
        ->toContain('<p class="r-v">Gel, gel, ne olursan ol yine gel,'."\n".'İster kâfir')
        ->toContain('<ul class="r-list"><li class="r-li">Kur&apos;ân-ı Kerîm</li>')
        ->toContain('<p class="r-sign">Aykut TOSUN</p>')
        ->toContain('Bu risaleyi PDF olarak indir')
        ->toContain('data-fs="1"')
        ->toContain('"@type":"Book"')
        ->toContain('"position":1')
        ->toContain('"encodingFormat":"application/pdf"')
        ->and(kulliyatToc($html))->toBe(['giris|Giriş', '1-imanin-ufku-ihsan|1. İmanın Ufku: İhsan', 'son-soz|Son Söz']);

    // İçindekiler çapaları gövdedeki başlık kimlikleriyle aynıdır.
    foreach (kulliyatToc($html) as $entry) {
        expect($html)->toContain('<h2 id="'.explode('|', $entry)[0].'" class="r-h">');
    }

    expect($book->readingMinutes())->toBe(1);
})->group('TG-APP-07', 'TG-APP-12');

test('bölüm eklenince içindekiler güncellenir (önbellekli sayfada da)', function (): void {
    config(['page-cache.enabled' => true]);
    $book = KulliyatFixtures::book();

    $before = kulliyatToc(kulliyatPage('/risale/ihsan'));
    $this->get('/risale/ihsan')->assertHeader(PageCache::HEADER, 'HIT');

    $book->update(['body' => [...KulliyatFixtures::body(), ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Kaynakça']], ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Giriş']]]]);

    $after = kulliyatToc(kulliyatPage('/risale/ihsan'));

    expect($before)->toHaveCount(3)
        ->and($after)->toBe([...$before, 'kaynakca|Kaynakça', 'giris-2|Giriş']);
})->group('TG-APP-12', 'TG-APP-24');

test('bölüm başlığı yoksa içindekiler hiç çizilmez', function (): void {
    KulliyatFixtures::book(attributes: ['body' => [['type' => 'paragraph', 'data' => ['text' => 'Tek paragraf.']]]]);

    expect(kulliyatPage('/risale/ihsan'))->not->toContain('data-test="icindekiler"');
})->group('TG-APP-12');

test('PDF indirme yalnızca PDF varsa, Sesli Dinle yalnızca ses varsa görünür', function (): void {
    $series = KulliyatFixtures::series();
    KulliyatFixtures::book($series, ['title' => 'Dosyasız', 'slug' => 'dosyasiz']);
    $full = KulliyatFixtures::withMedia(KulliyatFixtures::book($series, ['title' => 'Tam', 'slug' => 'tam']), audio: true);

    $bare = kulliyatPage('/risale/dosyasiz');
    expect($bare)->not->toContain('data-test="pdf-indir"')
        ->not->toContain('class="r-end"')
        ->not->toContain('data-test="sesli-dinle"')
        ->not->toContain('"workExample"');

    $html = kulliyatPage('/risale/tam');
    expect(substr_count($html, 'data-test="pdf-indir"'))->toBe(2)
        ->and($html)->toContain('data-test="sesli-dinle"')
        ->toContain('data-dinle-url="/i/dinle/eser/'.$full->id.'"');

    $this->get('/i/dinle/eser/'.$full->id)->assertNoContent();
})->group('TG-APP-21');

test('önceki/sonraki geçiş seri içindeki görünür eserler arasındadır', function (): void {
    $series = KulliyatFixtures::series();
    $other = KulliyatFixtures::series(['title' => 'Başka']);
    KulliyatFixtures::book($series, ['title' => 'İnsan', 'slug' => 'insan']);
    KulliyatFixtures::book($series, ['title' => 'Taslak', 'slug' => 'taslak', 'status' => ContentStatus::Draft, 'published_at' => null]);
    KulliyatFixtures::book($series, ['title' => 'İhsan', 'slug' => 'ihsan']);
    KulliyatFixtures::book($series, ['title' => 'Tevekkül', 'slug' => 'tevekkul']);
    KulliyatFixtures::book($other, ['title' => 'Başka eser', 'slug' => 'baska-eser']);

    $squash = static fn (string $html): string => (string) preg_replace('/\s+/u', ' ', $html);
    $first = $squash(kulliyatPage('/risale/insan'));
    $middle = $squash(kulliyatPage('/risale/ihsan'));
    $last = $squash(kulliyatPage('/risale/tevekkul'));

    expect($first)->not->toContain('data-test="onceki-risale"')
        ->toContain('<a class="next" href="/risale/ihsan" data-test="sonraki-risale"><small>Sonraki risale →</small><b>İhsan</b></a>')
        ->and($middle)->toContain('<a href="/risale/insan" data-test="onceki-risale"><small>← Önceki risale</small><b>İnsan</b></a>')
        ->toContain('href="/risale/tevekkul" data-test="sonraki-risale"')
        ->and($last)->not->toContain('data-test="sonraki-risale"')
        ->and(kulliyatPage('/risale/baska-eser'))->not->toContain('data-test="risale-gecis"');
});

test('görünmeyen, çöp kutusundaki, serisi gizli veya olmayan eser 404; sondaki eğik çizgi 301', function (): void {
    $series = KulliyatFixtures::series();
    KulliyatFixtures::book($series, ['slug' => 'taslak', 'status' => ContentStatus::Draft, 'published_at' => null]);
    KulliyatFixtures::book($series, ['slug' => 'yarin', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    KulliyatFixtures::book($series, ['slug' => 'silinen'])->delete();
    $hidden = KulliyatFixtures::series(['title' => 'Gizli', 'status' => ContentStatus::Draft, 'published_at' => null]);
    KulliyatFixtures::book($hidden, ['slug' => 'gizli-seride']);
    KulliyatFixtures::book($series, ['slug' => 'ihsan']);

    foreach (['/risale/taslak', '/risale/yarin', '/risale/silinen', '/risale/gizli-seride', '/risale/olmayan', '/risale/Ihsan'] as $path) {
        $this->get($path)->assertNotFound();
    }

    // Laravel'in test istemcisi sondaki eğik çizgiyi kırptığından istek çekirdeğe doğrudan verilir.
    foreach (['/risale/ihsan/' => '/risale/ihsan', '/kitaplar/' => '/kitaplar'] as $legacy => $current) {
        $response = app(Kernel::class)->handle(Request::create('http://localhost'.$legacy));

        expect($response->getStatusCode())->toBe(301)
            ->and($response->headers->get('Location'))->toBe($current);
    }

    $this->get('/risale/ihsan')->assertOk();
})->group('TG-APP-02');

test('zamanlanmış eser saati gelince okuyucuda açılır', function (): void {
    KulliyatFixtures::book(attributes: ['slug' => 'yarin', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addHour()]);

    $this->get('/risale/yarin')->assertNotFound();
    Carbon::setTestNow(Carbon::now()->addHours(2));
    $this->get('/risale/yarin')->assertOk();
})->group('TG-APP-02');

test('önizleme: imzasız 403; imzalı adres taslak eseri ve seriyi noindex ile gösterir', function (): void {
    $series = KulliyatFixtures::series(['title' => 'Taslak seri', 'status' => ContentStatus::Draft, 'published_at' => null]);
    $book = KulliyatFixtures::withMedia(KulliyatFixtures::book($series, ['title' => 'Taslak eser', 'status' => ContentStatus::Draft, 'published_at' => null]));
    $preview = app(PreviewUrl::class);

    $this->get('/onizleme/eser/'.$book->id)->assertForbidden();
    $this->get('/onizleme/kulliyat-serisi/'.$series->id)->assertForbidden();
    $this->get($preview->generate('makale', $book->id))->assertNotFound();

    $bookResponse = $this->get($preview->generate(ContentType::Eser->value, $book->id))
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    expect((string) $bookResponse->getContent())->toContain('Taslak eser')
        ->toContain('<meta name="robots" content="noindex,follow">')
        ->toContain('data-test="icindekiler"')
        ->and($bookResponse->headers->get('Cache-Control'))->toContain('no-store');

    $seriesHtml = (string) $this->get($preview->generate(ContentType::KulliyatSerisi->value, $series->id))->assertOk()->getContent();
    expect($seriesHtml)->toContain('<h2>Taslak seri</h2>')->toContain('Yakında…')
        ->not->toContain('data-test="kulliyat-sekmeler"');

    KulliyatFixtures::series(['title' => 'İrfan Risaleleri', 'sort_order' => 1]);
    $series->update(['sort_order' => 2]);
    $tabbedPreview = (string) $this->get($preview->generate(ContentType::KulliyatSerisi->value, $series->id))->assertOk()->getContent();
    expect($tabbedPreview)
        ->toContain('data-test="kulliyat-sekmeler"')
        ->toMatch('/<a href="\/kitaplar\/taslak-seri" class="on"\s+aria-current="page"\s+data-test="kulliyat-sekme-taslak-seri">Taslak seri<\/a>/');

    $this->get($preview->generate(ContentType::Eser->value, 999999))->assertNotFound();
    $this->get($preview->generate(ContentType::KulliyatSerisi->value, 999999))->assertNotFound();
})->group('TG-APP-03');

test('külliyat sayfaları katı CSP ile uyumludur ve etkileşimli öğeler data-test taşır', function (string $path): void {
    KulliyatFixtures::withMedia(KulliyatFixtures::book(), audio: true);
    KulliyatFixtures::series(['title' => 'Yakında serisi']);

    $html = kulliyatPage($path);

    preg_match_all('/<(a|button|input|select|textarea)\b[^>]*>/i', $html, $elements);

    expect($html)->not->toMatch('/\son[a-z]+\s*=/i')
        ->and($html)->not->toMatch('/<[^>]+\sstyle\s*=/i')
        ->and($html)->not->toContain('<style')
        ->and(array_values(array_filter($elements[0], static fn (string $tag): bool => ! str_contains($tag, 'data-test='))))->toBe([]);
})->with(['/kitaplar', '/kitaplar/yakinda-serisi', '/risale/ihsan'])->group('TG-SEC-08', 'TG-TST-04');

test('okuyucu ve liste sabit sayıda sorguyla çizilir (N+1 yok); uzun risale hızlı çizilir', function (): void {
    $series = KulliyatFixtures::series();
    $long = array_merge(...array_fill(0, 60, KulliyatFixtures::body()));

    foreach (range(1, 6) as $number) {
        KulliyatFixtures::withMedia(KulliyatFixtures::book($series, ['title' => 'Risale '.$number, 'slug' => 'risale-'.$number, 'body' => $long]), audio: true);
    }
    KulliyatFixtures::series(['title' => 'Yakında']);

    $count = static function (string $path): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        test()->get($path)->assertOk();
        $queries = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $queries;
    };

    $count('/kitaplar');
    $listQueries = $count('/kitaplar');
    $count('/kitaplar/yakinda');
    $tabQueries = $count('/kitaplar/yakinda');
    $count('/risale/risale-3');
    $readerQueries = $count('/risale/risale-3');

    $started = hrtime(true);
    $this->get('/risale/risale-3')->assertOk();
    $elapsedMs = (hrtime(true) - $started) / 1e6;

    // Kabuk (ayarlar, menüler) + seriler + eserler + medya; okuyucu: eser + seri + medya + komşular.
    expect($listQueries)->toBeLessThanOrEqual(8)
        ->and($tabQueries)->toBeLessThanOrEqual(8)
        ->and($readerQueries)->toBeLessThanOrEqual(8)
        ->and(Book::query()->where('slug', 'risale-3')->sole()->tableOfContents())->toHaveCount(180)
        ->and($elapsedMs)->toBeLessThan(1500);
});

test('risale okuyucusunda kapak görseli LCP için öncelikli ve head ön yüklemeli yüklenir', function (): void {
    KulliyatFixtures::withMedia(KulliyatFixtures::book());

    $html = kulliyatPage('/risale/ihsan');

    expect($html)
        ->toMatch('/<link rel="preload" as="image"[^>]+fetchpriority="high">/')
        ->toContain('fetchpriority="high"')
        ->toContain('loading="eager"')
        ->not->toMatch('/<div class="r-intro">(?:(?!<\/picture>).)*loading="lazy"/s');
})->group('TG-TST-10', 'TG-APP-24');
