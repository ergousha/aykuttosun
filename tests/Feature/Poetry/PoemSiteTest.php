<?php

declare(strict_types=1);

use App\Domain\Content\ContentOrder;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Poetry\PoemCategory;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PreviewUrl;
use App\Models\Poem;
use App\Support\PageCache\PageCache;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Media\CreatesMedia;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function sitePoem(array $attributes = []): Poem
{
    return Poem::query()->create([
        'title' => 'Edeb Yâ Hû',
        'body' => "Ey tâlibim, edeb sana yol olsun,\nİkrârın dilinde değil, hâl olsun,\nBir bakışın kırık kalbe bal olsun,\nBu yolun ilk nişânesi edebdir.\n\nBir kapıya ikrâr verdin, sâdık ol,\nAhde vefâ göster, gönlü açık ol.",
        'signature' => "Aykut TOSUN\n16.11.2026",
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
        ...$attributes,
    ]);
}

function poemHtml(string $path): string
{
    return (string) test()->get($path)->assertOk()->getContent();
}

test('şiir sayfası eski sitenin işaretlemesini verir: kıta başına <p>, mısralar satır sonuyla, imza son kıta', function (): void {
    $poem = sitePoem(['body' => "Bir \"gül\" <açsa> bağ-ı Hakk'ta,\r\nDiken olma yâre sen,   \r\n\r\n\r\n\r\nGayrıya verilen nûra,\nKaranlık olma nâre sen."]);

    $html = poemHtml('/siir/'.$poem->slug);

    expect($html)
        ->toContain('<div class="prose poem" data-test="siir-metni"><p>Bir &quot;gül&quot; &lt;açsa&gt; bağ-ı Hakk&apos;ta,'."\n".'Diken olma yâre sen,</p><p>Gayrıya verilen nûra,'."\n".'Karanlık olma nâre sen.</p><p>Aykut TOSUN'."\n".'16.11.2026</p></div>')
        ->toContain('<article class="reader" data-test="siir-okuma">')
        ->toContain('<h1>Edeb Yâ Hû</h1>')
        ->toContain('<p>Şiir · Aykut Tosun</p>')
        ->toContain('<a href="/siirler" data-test="breadcrumb-link">Şiirler</a>')
        ->toContain('data-fs="-1"')
        ->toContain('data-share-title="Edeb Yâ Hû – Şiir | Aykut Tosun"')
        ->not->toContain('style=')
        ->not->toMatch('/\son[a-z]+=/');
})->group('TG-APP-10');

test('şiir sayfasının baş etiketleri ve JSON-LD\'si eski build.js ile aynı kurallarla', function (): void {
    $poem = sitePoem(['slug' => 'edeb-ya-hu']);

    $html = poemHtml('/siir/edeb-ya-hu');

    expect($html)
        ->toContain('<title>Edeb Yâ Hû – Şiir | Aykut Tosun</title>')
        ->toContain('<meta name="description" content="Ey tâlibim, edeb sana yol olsun, / İkrârın dilinde değil, hâl olsun, / Bir bakışın kırık kalbe bal olsun,">')
        ->toContain('<link rel="canonical" href="'.config('app.url').'/siir/edeb-ya-hu">')
        ->toContain('<meta property="og:type" content="article">')
        ->toContain('"@type":"CreativeWork","genre":"Şiir","name":"Edeb Yâ Hû"')
        ->toContain('"text":"Ey tâlibim, edeb sana yol olsun,\nİkrârın dilinde değil')
        ->toContain('16.11.2026"')
        ->toContain('"name":"Şiirler","item":"'.config('app.url').'/siirler"')
        ->toContain('index,follow');

    expect($poem->metaDescription())->toBe('Ey tâlibim, edeb sana yol olsun, / İkrârın dilinde değil, hâl olsun, / Bir bakışın kırık kalbe bal olsun,');
})->group('TG-APP-10');

test('yazılış tarihi sayfa başlığında ve listede Türkçe tarih olarak görünür', function (): void {
    $poem = sitePoem(['written_at' => '2026-11-16']);

    expect(poemHtml('/siir/'.$poem->slug))->toContain('<p>Şiir · Aykut Tosun · 16 Kasım 2026</p>')
        ->and(poemHtml('/siirler'))->toMatch('/<time\s+datetime="2026-11-16">16 Kasım 2026<\/time>/');
})->group('TG-APP-10');

test('liste: görünür şiirler varsayılan yeniden eskiye (ve elle sıra seçiliyse panel sırasıyla) numaralıdır; taslak, arşiv, zamanı gelmemiş ve silinen yoktur', function (): void {
    $older = sitePoem(['title' => 'Birinci Şiir', 'sort_order' => 1, 'published_at' => Carbon::now()->subDays(3)]);
    $newer = sitePoem(['title' => 'İkinci Şiir', 'sort_order' => 2, 'published_at' => Carbon::now()->subDay()]);
    sitePoem(['title' => 'Taslak Şiir', 'status' => ContentStatus::Draft, 'published_at' => null]);
    sitePoem(['title' => 'Arşiv Şiir', 'status' => ContentStatus::Archived]);
    sitePoem(['title' => 'Yarınki Şiir', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    sitePoem(['title' => 'Silinen Şiir'])->delete();

    $html = poemHtml('/siirler');

    expect($html)
        ->toContain('<title>Şiirler | Aykut Tosun</title>')
        ->toContain('content="Aykut Tosun’un aşk, hâl ve hakikat üzerine tasavvufî şiirleri. İkinci Şiir, Birinci Şiir…"')
        ->toContain('"@type":"CollectionPage"')
        ->toContain('<a href="/" data-test="breadcrumb-link">Ana Sayfa</a>')
        ->toContain('data-test="siir-siralama"')
        ->toContain('<option value="yeni" selected>Yeniden eskiye</option>')
        ->toContain('<option value="eski">Eskiden yeniye</option>')
        ->not->toContain('<option value="varsayilan"')
        ->toMatch('/<a class="row" href="\/siir\/'.$newer->slug.'" data-test="siir-satiri"[^>]*><span\s+class="num">1<\/span>/')
        ->toMatch('/<a class="row" href="\/siir\/'.$older->slug.'" data-test="siir-satiri"[^>]*><span\s+class="num">2<\/span>/')
        ->toContain('Ey tâlibim, edeb sana yol olsun, İkrârın dilinde değil, hâl olsun, Bir bakışın kırık…')
        ->not->toContain('Taslak Şiir')
        ->not->toContain('Arşiv Şiir')
        ->not->toContain('Yarınki Şiir')
        ->not->toContain('Silinen Şiir')
        ->not->toContain('style=');

    expect(strpos($html, 'İkinci Şiir'))->toBeLessThan(strpos($html, 'Birinci Şiir'))
        ->and(Poem::visible()->count())->toBe(2);

    Poem::setListOrder(ContentOrder::Manual);
    $manualHtml = poemHtml('/siirler');

    expect($manualHtml)
        ->toContain('<option value="varsayilan" selected>Varsayılan sıra</option>')
        ->and(strpos($manualHtml, 'Birinci Şiir'))->toBeLessThan(strpos($manualHtml, 'İkinci Şiir'));
})->group('TG-APP-02');

test('şiir yokken liste boş durum metni gösterir', function (): void {
    expect(poemHtml('/siirler'))->toContain('Henüz yayımlanmış şiir yok.')
        ->and(Poem::visible()->count())->toBe(0);
});

test('görünmeyen şiir ve bilinmeyen adres ziyaretçiye 404', function (array $attributes): void {
    $poem = sitePoem($attributes);

    if ($attributes === []) {
        $poem->delete();
    }

    $this->get('/siir/'.$poem->slug)->assertNotFound();
})->with([
    'taslak' => [['status' => ContentStatus::Draft, 'published_at' => null]],
    'arşiv' => [['status' => ContentStatus::Archived]],
    'zamanlanmış' => [['status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addHour()]],
    'çöp kutusu' => [[]],
])->group('TG-APP-02');

test('olmayan ve geçersiz şiir adresi 404', function (): void {
    $this->get('/siir/olmayan-siir')->assertNotFound();
    $this->get('/siir/%C5%9Fiir')->assertNotFound();
});

test('eski adresler: sondaki eğik çizgi 301 ile eğik çizgisize gider', function (): void {
    $poem = sitePoem(['slug' => 'mirac']);

    // Laravel'in test istemcisi sondaki eğik çizgiyi kırptığı için istek çekirdeğe doğrudan verilir.
    foreach (['/siirler/' => '/siirler', '/siir/mirac/' => '/siir/mirac'] as $from => $to) {
        $response = app(Kernel::class)->handle(Request::create('http://localhost'.$from));

        expect($response->getStatusCode())->toBe(301)
            ->and($response->headers->get('Location'))->toBe($to);
    }

    $this->get('/siir/mirac')->assertOk()->assertSee($poem->title);
})->group('TG-APP-24');

test('önceki/sonraki yalnızca görünür şiirler arasında, aktif liste sırasıyla', function (): void {
    $a = sitePoem(['title' => 'Bir', 'sort_order' => 1, 'published_at' => Carbon::now()->subDays(3)]);
    sitePoem(['title' => 'Taslak', 'sort_order' => 2, 'status' => ContentStatus::Draft, 'published_at' => null]);
    $c = sitePoem(['title' => 'Üç', 'sort_order' => 3, 'published_at' => Carbon::now()->subDays(2)]);
    $d = sitePoem(['title' => 'Dört', 'sort_order' => 3, 'published_at' => Carbon::now()->subDay()]);

    expect(poemHtml($d->path()))
        ->not->toContain('data-test="siir-onceki"')
        ->toMatch('#<a class="next" href="'.$c->path().'" data-test="siir-sonraki"><small>Sonraki\s+→</small><b>Üç</b></a>#u');

    expect(poemHtml($c->path()))
        ->toMatch('#<a href="'.$d->path().'" data-test="siir-onceki"><small>←\s+Önceki</small><b>Dört</b></a>#u')
        ->toContain('href="'.$a->path().'" data-test="siir-sonraki"');

    expect(poemHtml($a->path()))
        ->toContain('href="'.$c->path().'" data-test="siir-onceki"')
        ->not->toContain('data-test="siir-sonraki"');

    Poem::setListOrder(ContentOrder::Manual);

    expect(poemHtml($a->path()))
        ->not->toContain('data-test="siir-onceki"')
        ->toMatch('#<a class="next" href="'.$c->path().'" data-test="siir-sonraki"><small>Sonraki\s+→</small><b>Üç</b></a>#u');

    expect(poemHtml($c->path()))
        ->toMatch('#<a href="'.$a->path().'" data-test="siir-onceki"><small>←\s+Önceki</small><b>Bir</b></a>#u')
        ->toContain('href="'.$d->path().'" data-test="siir-sonraki"');

    expect(poemHtml($d->path()))
        ->toContain('href="'.$c->path().'" data-test="siir-onceki"')
        ->not->toContain('data-test="siir-sonraki"');
});

test('Sesli Dinle yalnızca yayımlanmış ses varsa: oynatıcı sayfada, gösterge listede; yoksa hiç işaretleme yok', function (): void {
    $withAudio = sitePoem(['title' => 'Sesli Şiir', 'sort_order' => 1]);
    $withAudio->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, attributes: ['duration' => 95]));
    $silent = sitePoem(['title' => 'Sessiz Şiir', 'sort_order' => 2]);
    $pending = sitePoem(['title' => 'İşlenen Ses', 'sort_order' => 3]);
    $pending->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, MediaStatus::Pending));

    expect(poemHtml($withAudio->path()))
        ->toContain('data-test="sesli-dinle"')
        ->toContain('data-dinle-url="/i/dinle/siir/'.$withAudio->id.'"')
        ->toContain('aria-label="Oynat: Sesli Şiir"')
        ->toContain('>1:35<');

    expect(poemHtml($silent->path()))->not->toContain('sesli-dinle')->not->toContain('Sesli Dinle');
    expect(poemHtml($pending->path()))->not->toContain('sesli-dinle');

    $list = poemHtml('/siirler');

    expect(substr_count($list, 'data-test="sesli-dinle-simge"'))->toBe(1)
        ->and($list)->toContain('class="sesli-dinle-simge siir-simge"');

    $this->get('/i/dinle/siir/'.$withAudio->id)->assertNoContent();
    $this->get('/i/dinle/siir/'.$silent->id)->assertNotFound();
})->group('TG-APP-21', 'TG-APP-25');

test('PDF olarak indir yalnızca PDF varsa', function (): void {
    $poem = sitePoem();

    expect(poemHtml($poem->path()))->not->toContain('pdf-indir');

    $pdf = CreatesMedia::make(MediaType::Pdf);
    $poem->syncMedia(MediaRole::Pdf, $pdf);

    expect(poemHtml($poem->path()))
        ->toContain('<p class="download-row">')
        ->toContain('href="/media/'.$pdf->path.'" target="_blank" rel="noopener" download')
        ->toContain('PDF olarak indir');
})->group('TG-APP-21');

test('liste sorgu sayısı şiir ve ses sayısıyla artmaz (N+1 yok)', function (): void {
    $countQueries = function (): int {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        app(PageCache::class)->bump();
        $this->get('/siirler')->assertOk();
        DB::flushQueryLog();

        return $queries;
    };

    $this->get('/siirler');

    foreach (range(1, 2) as $i) {
        sitePoem(['title' => 'Şiir '.$i])->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
    }

    $few = $countQueries();

    foreach (range(3, 10) as $i) {
        $poem = sitePoem(['title' => 'Şiir '.$i]);

        if ($i % 2 === 0) {
            $poem->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
        }
    }

    $many = $countQueries();

    expect(substr_count(poemHtml('/siirler'), 'data-test="siir-satiri"'))->toBe(10)
        ->and($many)->toBe($few)
        ->and($few)->toBeLessThanOrEqual(8);
});

test('zamanlanmış şiir saati gelince önbellekli listede ve kendi sayfasında görünür', function (): void {
    Carbon::setTestNow('2026-11-24 10:00:00');
    sitePoem(['title' => 'Bugünkü']);
    $scheduled = sitePoem(['title' => 'Yarının Şiiri', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::parse('2026-11-25 06:00:00')]);

    $this->get('/siirler')->assertHeader('X-Page-Cache', 'MISS')->assertDontSee('Yarının Şiiri');
    $this->get('/siirler')->assertHeader('X-Page-Cache', 'HIT');
    $this->get($scheduled->path())->assertNotFound();

    Carbon::setTestNow('2026-11-25 06:00:01');

    $this->get('/siirler')->assertOk()->assertSee('Yarının Şiiri');
    $this->get($scheduled->path())->assertOk()->assertSee('Yarının Şiiri');
})->group('TG-APP-02', 'TG-APP-24');

test('kaydetme, silme, geri yükleme ve ses bağlama tam sayfa önbelleğini anında yeniler', function (): void {
    $poem = sitePoem(['title' => 'İlk Başlık']);

    $this->get('/siirler')->assertSee('İlk Başlık');
    $this->get('/siirler')->assertHeader('X-Page-Cache', 'HIT');

    $poem->update(['title' => 'Yeni Başlık']);
    $this->get('/siirler')->assertHeader('X-Page-Cache', 'MISS')->assertSee('Yeni Başlık');

    $poem->delete();
    $this->get('/siirler')->assertDontSee('Yeni Başlık');

    $poem->restore();
    $this->get('/siirler')->assertSee('Yeni Başlık');
    $this->get('/siirler')->assertHeader('X-Page-Cache', 'HIT');

    $poem->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
    $this->get('/siirler')->assertHeader('X-Page-Cache', 'MISS')->assertSee('data-test="sesli-dinle-simge"', false);
})->group('TG-APP-24');

test('önizleme: taslak şiir imzalı adresle site düzeninde, noindex ve önbelleksiz açılır; imzasız adres 403', function (): void {
    $draft = sitePoem(['title' => 'Taslak Şiir', 'status' => ContentStatus::Draft, 'published_at' => null]);
    $url = app(PreviewUrl::class)->generate('siir', $draft->id);

    expect($url)->toContain('/onizleme/siir/'.$draft->id.'?');

    $this->get($url)
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->assertSee('<meta name="robots" content="noindex,follow">', false)
        ->assertSee('<h1>Taslak Şiir</h1>', false)
        ->assertSee('data-test="siir-metni"', false);

    $this->get('/onizleme/siir/'.$draft->id)->assertForbidden();

    $draft->delete();
    $this->get($url)->assertNotFound();
})->group('TG-APP-03');

test('Şiirler, Nutuklar ve Hikmetler Divânı sekmeleri ve alt başlıkları doğru kayıtları ayırarak gösterir', function (): void {
    $siir = sitePoem(['title' => 'Aşk Yolu', 'category' => PoemCategory::Siir, 'sort_order' => 1]);
    $nutuk = sitePoem(['title' => 'İrfân Nutku', 'category' => PoemCategory::Nutuk, 'sort_order' => 1]);
    $hikmet = sitePoem(['title' => 'Gönül Hikmeti', 'category' => PoemCategory::Hikmet, 'sort_order' => 1]);
    sitePoem(['title' => 'Taslak Nutuk', 'category' => PoemCategory::Nutuk, 'status' => ContentStatus::Draft, 'published_at' => null]);

    $siirlerHtml = poemHtml('/siirler');
    expect($siirlerHtml)
        ->toContain('data-test="siir-ana-sekmeler"')
        ->toContain('data-test="siir-sekme-siirler"')
        ->toContain('data-test="siir-sekme-divan"')
        ->not->toContain('data-test="siir-divan-sekmeler"')
        ->toContain($siir->title)
        ->not->toContain($nutuk->title)
        ->not->toContain($hikmet->title);

    $divanHtml = poemHtml('/siirler/divan');
    expect($divanHtml)
        ->toContain('<title>Nutuklar ve Hikmetler Divânı | Aykut Tosun</title>')
        ->toContain('data-test="siir-ana-sekmeler"')
        ->toContain('data-test="siir-divan-sekmeler"')
        ->toContain('data-test="divan-nutuklar"')
        ->toContain('data-test="divan-hikmetler"')
        ->toContain($nutuk->title)
        ->toContain($hikmet->title)
        ->not->toContain($siir->title)
        ->not->toContain('Taslak Nutuk')
        ->not->toContain('style=')
        ->not->toMatch('/\son[a-z]+=/');

    $nutuklarHtml = poemHtml('/siirler/nutuklar');
    expect($nutuklarHtml)
        ->toContain('<title>Nutuklar – Nutuklar ve Hikmetler Divânı | Aykut Tosun</title>')
        ->toContain('data-test="siir-divan-sekmeler"')
        ->toContain($nutuk->title)
        ->not->toContain($hikmet->title)
        ->not->toContain($siir->title);

    $hikmetlerHtml = poemHtml('/siirler/hikmetler');
    expect($hikmetlerHtml)
        ->toContain('<title>Hikmetler – Nutuklar ve Hikmetler Divânı | Aykut Tosun</title>')
        ->toContain('data-test="siir-divan-sekmeler"')
        ->toContain($hikmet->title)
        ->not->toContain($nutuk->title)
        ->not->toContain($siir->title);
})->group('TG-APP-10', 'TG-SEC-08');

test('Divân ve alt başlıkları boşken kendi boş durum metinlerini gösterir', function (): void {
    expect(poemHtml('/siirler/divan'))
        ->toContain('Henüz yayımlanmış nutuk yok.')
        ->toContain('Henüz yayımlanmış hikmet yok.');

    expect(poemHtml('/siirler/nutuklar'))->toContain('Henüz yayımlanmış nutuk yok.');
    expect(poemHtml('/siirler/hikmetler'))->toContain('Henüz yayımlanmış hikmet yok.');
})->group('TG-APP-10');

test('Nutuk ve Hikmet okuma sayfaları kategoriye özel başlık, ekmek kırıntısı, JSON-LD ve kategori içi önceki/sonraki verir', function (): void {
    $siir = sitePoem(['title' => 'Şiir Bir', 'category' => PoemCategory::Siir, 'sort_order' => 1]);
    $nutuk1 = sitePoem(['title' => 'Nutuk Bir', 'category' => PoemCategory::Nutuk, 'sort_order' => 1, 'published_at' => Carbon::now()->subDays(2)]);
    $nutuk2 = sitePoem(['title' => 'Nutuk İki', 'category' => PoemCategory::Nutuk, 'sort_order' => 2, 'published_at' => Carbon::now()->subDay()]);
    $hikmet = sitePoem(['title' => 'Hikmet Bir', 'category' => PoemCategory::Hikmet, 'sort_order' => 1]);

    $nutukHtml = poemHtml($nutuk2->path());
    expect($nutukHtml)
        ->toContain('<title>Nutuk İki – Nutuk | Aykut Tosun</title>')
        ->toContain('<p>Nutuk · Aykut Tosun</p>')
        ->toContain('"@type":"CreativeWork","genre":"Nutuk","name":"Nutuk İki"')
        ->toContain('href="/siirler" data-test="breadcrumb-link">Şiirler</a>')
        ->toContain('href="/siirler/divan" data-test="breadcrumb-link">Nutuklar ve Hikmetler Divânı</a>')
        ->toContain('href="/siirler/nutuklar" data-test="breadcrumb-link">Nutuklar</a>')
        ->toContain('href="'.$nutuk1->path().'" data-test="siir-sonraki"')
        ->not->toContain('data-test="siir-onceki"')
        ->not->toContain($siir->path())
        ->not->toContain($hikmet->path());

    $hikmetHtml = poemHtml($hikmet->path());
    expect($hikmetHtml)
        ->toContain('<title>Hikmet Bir – Hikmet | Aykut Tosun</title>')
        ->toContain('<p>Hikmet · Aykut Tosun</p>')
        ->toContain('"@type":"CreativeWork","genre":"Hikmet","name":"Hikmet Bir"')
        ->toContain('href="/siirler/hikmetler" data-test="breadcrumb-link">Hikmetler</a>')
        ->not->toContain('data-test="siir-onceki"')
        ->not->toContain('data-test="siir-sonraki"');
})->group('TG-APP-10');

test('Divân ve alt başlık sayfalarının sondaki eğik çizgileri 301 ile eğik çizgisize gider ve sorgu sayısı sabit kalır', function (): void {
    foreach (['/siirler/divan/' => '/siirler/divan', '/siirler/nutuklar/' => '/siirler/nutuklar', '/siirler/hikmetler/' => '/siirler/hikmetler'] as $from => $to) {
        $response = app(Kernel::class)->handle(Request::create('http://localhost'.$from));

        expect($response->getStatusCode())->toBe(301)
            ->and($response->headers->get('Location'))->toBe($to);
    }

    $countQueries = function (): int {
        $queries = 0;
        DB::listen(function () use (&$queries): void {
            $queries++;
        });
        app(PageCache::class)->bump();
        $this->get('/siirler/divan')->assertOk();
        DB::flushQueryLog();

        return $queries;
    };

    $this->get('/siirler/divan');
    sitePoem(['title' => 'Nutuk 1', 'category' => PoemCategory::Nutuk])->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
    sitePoem(['title' => 'Hikmet 1', 'category' => PoemCategory::Hikmet])->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
    $few = $countQueries();

    foreach (range(2, 6) as $i) {
        sitePoem(['title' => 'Nutuk '.$i, 'category' => PoemCategory::Nutuk])->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
        sitePoem(['title' => 'Hikmet '.$i, 'category' => PoemCategory::Hikmet])->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio));
    }

    expect($countQueries())->toBe($few)
        ->and($few)->toBeLessThanOrEqual(8);
})->group('TG-APP-24');

test('şiirler sunucu sırası istemci veri öznitelikleriyle (aynı gün, null written_at ve sort_order bağ-bozucu dahil) birebir örtüşür', function (): void {
    sitePoem(['title' => 'Tarihsiz Sabah', 'written_at' => null, 'published_at' => '2026-05-10 08:00:00', 'sort_order' => 1]);
    sitePoem(['title' => 'Yazılış Aynı Gün Öğle', 'written_at' => '2026-05-10', 'published_at' => '2026-05-10 12:00:00', 'sort_order' => 2]);
    sitePoem(['title' => 'Aynı An Yüksek Sıra', 'written_at' => '2026-05-10', 'published_at' => '2026-05-10 12:00:00', 'sort_order' => 9]);
    sitePoem(['title' => 'Yeni Gün', 'written_at' => '2026-05-11', 'published_at' => '2026-05-09 10:00:00', 'sort_order' => 1]);

    $html = poemHtml('/siirler');
    preg_match_all('/<a\b[^>]*data-sira-oge\b[^>]*>/i', $html, $matches);

    $domMeta = array_map(static function (string $tag): array {
        $attr = static fn (string $name): int => preg_match('/data-sira-'.$name.'="(\d+)"/', $tag, $m) ? (int) $m[1] : 0;

        return ['gun' => $attr('gun'), 'tarih' => $attr('tarih'), 'sira' => $attr('sira'), 'id' => $attr('id')];
    }, $matches[0]);

    $domIds = array_column($domMeta, 'id');
    $clientSorted = $domMeta;
    usort($clientSorted, static fn (array $a, array $b): int => ($b['gun'] <=> $a['gun'])
        ?: ($b['tarih'] <=> $a['tarih'])
        ?: ($b['sira'] <=> $a['sira'])
        ?: ($b['id'] <=> $a['id']));

    expect($domIds)->toHaveCount(4)
        ->and($domIds)->toBe(array_column($clientSorted, 'id'));
})->group('TG-APP-10');
