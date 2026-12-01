<?php

declare(strict_types=1);

use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Pages\PageTemplate;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PreviewUrl;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\SystemPageController;
use App\Models\ContactChannel;
use App\Models\Page;
use App\Support\Site\SiteRoutes;
use Database\Seeders\Modules\PageSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Symfony\Component\HttpFoundation\Response;
use Tests\Support\Media\CreatesMedia;

beforeEach(function (): void {
    Storage::fake('media', ['url' => '/media']);
});

/**
 * Laravel'in test istemcisi sondaki eğik çizgiyi kırptığı için istek çekirdeğe doğrudan verilir.
 */
function pagesRawGet(string $uri): Response
{
    return app(Kernel::class)->handle(Request::create('http://localhost'.$uri));
}

/**
 * Katı CSP (K-B3-07): nonce'suz betik, satır içi olay işleyicisi, style özniteliği veya <style> yok.
 *
 * @return list<string>
 */
function pagesCspProblems(TestResponse $response): array
{
    $html = (string) $response->getContent();
    preg_match('/<script[^>]*\snonce="([^"]+)"/', $html, $nonce);
    $problems = [];

    preg_match_all('/<script\b[^>]*>/i', $html, $scripts);

    foreach ($scripts[0] as $tag) {
        if (! str_contains($tag, 'nonce="'.($nonce[1] ?? '-').'"')) {
            $problems[] = $tag;
        }
    }

    preg_match_all('/<[a-z][^>]*\s(?:on[a-z]+|style)\s*=\s*["\'][^>]*>|<style\b/i', $html, $inline);

    return [...$problems, ...$inline[0]];
}

/**
 * @return array<string, mixed> sayfanın JSON-LD "@graph"ı, türüne göre
 */
function pagesJsonLd(TestResponse $response): array
{
    preg_match('#<script type="application/ld\+json"[^>]*>(.*?)</script>#s', (string) $response->getContent(), $match);
    $graph = json_decode($match[1] ?? '{}', true)['@graph'] ?? [];

    return collect($graph)->keyBy('@type')->all();
}

function pagesChannel(ContactGroup $group, ContactChannelType $type, string $label, string $handle, string $url, array $extra = []): ContactChannel
{
    return ContactChannel::query()->create(['group' => $group, 'type' => $type, 'label' => $label, 'handle' => $handle, 'url' => $url, ...$extra]);
}

test('biyografi eski sitenin işaretlemesiyle çizilir: unvan, etiketler, giriş, paragraflar, âyet kutusu, bağlantılar', function (): void {
    pagesChannel(ContactGroup::Author, ContactChannelType::YouTube, 'YouTube', '@aykuttosunofficial', 'https://www.youtube.com/@aykuttosunofficial');
    pagesChannel(ContactGroup::Author, ContactChannelType::Instagram, 'Instagram', '@aykuttosunofficial', 'https://www.instagram.com/aykuttosunofficial/');
    pagesChannel(ContactGroup::Author, ContactChannelType::Email, 'E-posta', 'yazar@ornek.test', '');
    Page::factory()->system(PageTemplate::Biography)->published()->create();

    $response = $this->get('/aykut-tosun')->assertOk()
        ->assertSee('<title>Aykut Tosun Kimdir? Biyografi | Aykut Tosun</title>', false)
        ->assertSee('<meta property="og:type" content="profile">', false)
        ->assertSee('<link rel="canonical" href="'.config('app.url').'/aykut-tosun">', false)
        ->assertSeeInOrder([
            '<div class="crumbs">', 'Ana Sayfa', 'Aykut Tosun', '<h1>Aykut Tosun</h1>',
            '<p>Eğitimci · Neyzen · Müzisyen · Araştırmacı · Mutasavvıf</p>',
            '<div class="bio-top bio-top-solo">',
            '<p class="prose bio-lead" data-test="biyografi-giris">Aykut Tosun, eğitimci ve neyzendir.</p>',
            '<div class="tags"', '<span class="tag">Ney</span>', '<span class="tag">Eğitim</span>',
            '<div class="prose mt" data-test="biyografi-metni">', '<p>Ney ve müzik terapi eğitimi vermiştir.</p>',
            '<div class="verse mt"', '<blockquote>“De ki: Hiç bilenlerle bilmeyenler bir olur mu?”</blockquote>', '<span class="src">Zümer Sûresi, 39/9</span>',
            '<p class="mt prose">Bilgi hikmete dönüşmelidir.</p>',
            '<div class="listen">', 'href="/sohbetler"', 'Sohbetler',
            'href="https://www.youtube.com/@aykuttosunofficial" target="_blank"', 'rel="noopener"', 'YouTube',
            'href="https://www.instagram.com/aykuttosunofficial/" target="_blank"', 'rel="noopener"', 'Instagram',
        ], false)
        ->assertDontSee('<picture>', false)
        ->assertDontSee('data-sesli-dinle', false);

    $graph = pagesJsonLd($response);
    $person = $graph['ProfilePage']['mainEntity'];

    expect(pagesCspProblems($response))->toBe([])
        ->and($graph)->toHaveKeys(['ProfilePage', 'BreadcrumbList'])
        ->and($person)->toMatchArray([
            '@type' => 'Person',
            '@id' => config('app.url').'/#aykut-tosun',
            'name' => 'Aykut Tosun',
            'jobTitle' => 'Eğitimci, Neyzen, Müzisyen, Araştırmacı, Mutasavvıf',
            'description' => 'Aykut Tosun, eğitimci ve neyzendir.',
            'knowsAbout' => ['Tasavvuf', 'İrfan', 'Mesnevî-i Şerîf', 'Ney', 'Müzik Terapi', 'İslam Ahlâkı'],
            'sameAs' => ['https://www.youtube.com/@aykuttosunofficial', 'https://www.instagram.com/aykuttosunofficial/', 'https://www.tefekkurdenizi.com/'],
        ])
        ->and($person['affiliation']['name'])->toBe('Tefekkür Denizi İrfan Okulu')
        ->and($person)->not->toHaveKey('image');
});

test('biyografi portresi medya kütüphanesinden duyarlı görsel olarak gelir; paylaşım görseli ve kişi görseli olur', function (): void {
    $page = Page::factory()->system(PageTemplate::Biography)->published()->create();
    $portrait = CreatesMedia::make(MediaType::Image, MediaStatus::Ready, ['alt' => 'Portre']);
    $page->syncMedia(MediaRole::Portrait, $portrait);

    $response = $this->get('/aykut-tosun')->assertOk()
        ->assertSee('<div class="bio-top">', false)
        ->assertSee('<picture>', false)
        ->assertSee('alt="Aykut Tosun"', false)
        ->assertSee('fetchpriority="high"', false)
        ->assertSee('<meta property="og:image" content="'.config('app.url').$portrait->url().'">', false);

    expect(pagesJsonLd($response)['ProfilePage']['mainEntity']['image'])->toBe(config('app.url').$portrait->url());
});

test('Tefekkürîlik sistem sayfası tek sekmede sekme çubuğunu gizler; metin, JSON-LD ve katı CSP ile çizilir', function (): void {
    $page = Page::factory()->system(PageTemplate::Tefekkurilik)->published()->create();

    $response = $this->get('/tefekkurilik')->assertOk()
        ->assertSee('<title>Tefekkürîlik · Tefekkür Denizi İrfan Okulu | Aykut Tosun</title>', false)
        ->assertSee('<link rel="canonical" href="'.config('app.url').'/tefekkurilik">', false)
        ->assertDontSee('data-test="tefekkurilik-sekmeler"', false)
        ->assertSeeInOrder([
            '<div class="crumbs">', 'Ana Sayfa', 'Tefekkürîlik',
            '<h1>Tefekkürîlik</h1>',
            '<div class="prose tefekkurilik-metin" data-test="tefekkurilik-metni">',
            'Tefekkürîlik, Aykut Tosun’un rehberliğinde şekillenen bu irfan yolunun adıdır.',
            'Bu yolda en ince terbiyelerden biri, insanın kendi iyiliği hakkındaki kanaatini de hesaba katabilmesidir.',
            'Yolumuzun gönülde beslemek istediği muhabbetin ölçüsü, en yakınımızdakine kadar uzanan bu inceliktir.',
        ], false)
        ->assertDontSee('data-sesli-dinle', false);

    $graph = pagesJsonLd($response);

    expect(pagesCspProblems($response))->toBe([])
        ->and($graph)->toHaveKeys(['AboutPage', 'BreadcrumbList'])
        ->and($graph['AboutPage'])->toMatchArray([
            '@type' => 'AboutPage',
            'url' => config('app.url').'/tefekkurilik',
            'inLanguage' => 'tr-TR',
            'name' => 'Tefekkürîlik',
        ])
        ->and($graph['AboutPage']['about']['name'])->toBe('Tefekkür Denizi İrfan Okulu');

    $page->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, MediaStatus::Ready, ['duration' => 75]));

    $this->get('/tefekkurilik')->assertOk()
        ->assertSee('data-test="sesli-dinle"', false)
        ->assertSee('data-dinle-url="/i/dinle/sayfa/'.$page->id.'"', false);
})->group('TG-APP-20', 'TG-APP-21');

test('Tefekkürîlik dinamik alt sekmeleri sekme çubuğu, boş gövde, gizli taslak, önizleme ve 3 seviyeli yol iziyle çalışır', function (): void {
    $this->seed(PageSeeder::class);

    $draft = Page::factory()->create([
        'template' => PageTemplate::TefekkurilikAlt,
        'title' => 'Taslak Sekme',
        'slug' => 'taslak-sekme',
        'status' => ContentStatus::Draft,
        'sort_order' => 15,
    ]);

    $rootResponse = $this->get('/tefekkurilik')->assertOk()
        ->assertSee('data-test="tefekkurilik-sekmeler"', false)
        ->assertSeeInOrder([
            'data-test="tefekkurilik-sekme-tefekkurilik"',
            'data-test="tefekkurilik-sekme-tefekkuriligin-sembolu"',
            'data-test="tefekkurilik-sekme-tefekkur-denizi-irfan-okulu"',
        ], false)
        ->assertDontSee('Taslak Sekme');

    expect((string) $rootResponse->getContent())
        ->toMatch('/href="\/tefekkurilik"[^>]*aria-current="page"[^>]*data-test="tefekkurilik-sekme-tefekkurilik"/')
        ->and(pagesCspProblems($rootResponse))->toBe([]);

    // Boş gövdeli "Tefekkürîliğin Sembolü" hatasız çizilir.
    $symbolResponse = $this->get('/tefekkurilik/tefekkuriligin-sembolu')->assertOk()
        ->assertSee('<h1>Tefekkürîliğin Sembolü</h1>', false)
        ->assertSee('data-test="tefekkurilik-sekmeler"', false)
        ->assertDontSee('data-test="tefekkurilik-metni"', false);

    expect((string) $symbolResponse->getContent())
        ->toMatch('/href="\/tefekkurilik\/tefekkuriligin-sembolu"[^>]*aria-current="page"[^>]*data-test="tefekkurilik-sekme-tefekkuriligin-sembolu"/')
        ->and(pagesCspProblems($symbolResponse))->toBe([]);

    // "Tefekkür Denizi İrfân Okulu" 3 seviyeli yol izi, metin ve JSON-LD ile çizilir.
    $schoolResponse = $this->get('/tefekkurilik/tefekkur-denizi-irfan-okulu')->assertOk()
        ->assertSeeInOrder(['Ana Sayfa', 'Tefekkürîlik', 'Tefekkür Denizi İrfân Okulu'], false)
        ->assertSee('Tefekkür Denizi İrfan Okulu, Aykut Tosun’un sohbetleri ve rehberliği', false);

    $graph = pagesJsonLd($schoolResponse);
    expect($graph)->toHaveKeys(['AboutPage', 'BreadcrumbList'])
        ->and($graph['AboutPage']['isPartOf']['url'])->toBe(config('app.url').'/tefekkurilik')
        ->and($graph['BreadcrumbList']['itemListElement'])->toHaveCount(3);

    // Taslak alt sekme 404 döner, imzalı önizlemede görünür ve sekme çubuğunda etkin işaretlenir.
    $this->get('/tefekkurilik/taslak-sekme')->assertNotFound();
    $previewUrl = app(PreviewUrl::class)->generate('sayfa', $draft->id);
    $this->get($previewUrl)->assertOk()
        ->assertSee('<h1>Taslak Sekme</h1>', false)
        ->assertSee('data-test="tefekkurilik-sekme-taslak-sekme"', false);

    // Sonda eğik çizgili alt sekme 301 ile eğik çizgisize yönlenir.
    $redirect = pagesRawGet('/tefekkurilik/tefekkur-denizi-irfan-okulu/');
    expect($redirect->getStatusCode())->toBe(301)
        ->and($redirect->headers->get('Location'))->toBe('/tefekkurilik/tefekkur-denizi-irfan-okulu');
})->group('TG-APP-20', 'TG-APP-03', 'TG-TST-10');

test('Tefekkürîlik sekme çubuğu alt sekme sayısı arttığında sabit sorgu sayısıyla çalışır (N+1 yok)', function (): void {
    config(['page-cache.enabled' => false]);
    $this->seed(PageSeeder::class);

    $measure = function (string $path): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get($path)->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    // İlk çağrıda ortak kabuk önbellekleri ısınır; ardından 2 alt sekme ile 10 alt sekme karşılaştırılır.
    $measure('/tefekkurilik');
    $baseRoot = $measure('/tefekkurilik');
    $baseSub = $measure('/tefekkurilik/tefekkur-denizi-irfan-okulu');

    for ($i = 3; $i <= 10; $i++) {
        Page::factory()->published()->create([
            'template' => PageTemplate::TefekkurilikAlt,
            'title' => 'Ek Sekme '.$i,
            'slug' => 'ek-sekme-'.$i,
            'sort_order' => $i * 10,
        ]);
    }

    // Eklenen kayıtlar önbelleği yenilediği için kabuğu bir kez ısıtıp sekme sorgusunu ölç.
    $measure('/tefekkurilik');

    expect($measure('/tefekkurilik'))->toBe($baseRoot)
        ->and($measure('/tefekkurilik/tefekkur-denizi-irfan-okulu'))->toBe($baseSub);
})->group('TG-APP-20', 'TG-TST-07');

test('Sesli Dinle: ses yüklenmemiş biyografi ve genel sayfada oynatıcı işaretlemesi hiç yoktur; ses yüklenince görünür', function (): void {
    $biography = Page::factory()->system(PageTemplate::Biography)->published()->create();
    $general = Page::factory()->published()->create(['title' => 'Sesli Sayfa']);

    $this->get('/aykut-tosun')->assertOk()->assertDontSee('data-sesli-dinle', false)->assertDontSee('Sesli Dinle');
    $this->get('/sayfa/sesli-sayfa')->assertOk()->assertDontSee('data-sesli-dinle', false);

    $biography->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, MediaStatus::Ready, ['duration' => 95]));
    $general->syncMedia(MediaRole::Audio, CreatesMedia::make(MediaType::Audio, MediaStatus::Ready, ['duration' => 30]));

    $this->get('/aykut-tosun')->assertOk()
        ->assertSee('data-test="sesli-dinle"', false)
        ->assertSee('data-dinle-url="/i/dinle/sayfa/'.$biography->id.'"', false)
        ->assertSee('1:35');
    $this->get('/sayfa/sesli-sayfa')->assertOk()->assertSee('data-dinle-url="/i/dinle/sayfa/'.$general->id.'"', false);
    $this->get('/i/dinle/sayfa/'.$general->id)->assertNoContent();
})->group('TG-APP-21');

test('iletişim sayfası iki sütunu B3\'ün iletişim kanallarından çizer; yeni kanal doğru sütunda hemen görünür', function (): void {
    pagesChannel(ContactGroup::School, ContactChannelType::Phone, 'Telefon', '0555 000 00 01', 'tel:+905550000001');
    pagesChannel(ContactGroup::School, ContactChannelType::Instagram, 'Instagram', '@okul', 'https://www.instagram.com/okul/');
    pagesChannel(ContactGroup::School, ContactChannelType::TikTok, 'TikTok', '@kapali', 'https://www.tiktok.com/@kapali', ['is_active' => false]);
    pagesChannel(ContactGroup::Author, ContactChannelType::YouTube, 'YouTube', '@yazar', 'https://www.youtube.com/@yazar');
    Page::factory()->system(PageTemplate::Contact)->published()->create(['fields' => ['school_heading' => 'İrfan Okulu', 'author_heading' => 'Aykut Tosun']]);

    $response = $this->get('/iletisim')->assertOk()
        ->assertHeader('X-Page-Cache', 'MISS')
        ->assertSee('<title>İletişim | Aykut Tosun</title>', false)
        ->assertSee('Aykut Tosun ve Tefekkür Denizi İrfan Okulu iletişim bilgileri', false)
        ->assertSeeInOrder([
            '<p>Sorularınız, etkinlik ve kayıt bilgileri için bize ulaşın.</p>',
            '<div class="grid g2">',
            'data-test="iletisim-okul"', '<h2>İrfan Okulu</h2>', '<div class="contact-list">',
            '<a href="tel:+905550000001"', '<span class="ci ph">', '<b>Telefon</b>', '<small>0555 000 00 01</small>',
            '<a href="https://www.instagram.com/okul/"', 'target="_blank" rel="noopener"', '<span class="ci ig">',
            'data-test="iletisim-aykut"', '<h2>Aykut Tosun</h2>', '<span class="ci yt">', '<b>YouTube</b>', '<small>@yazar</small>',
        ], false)
        ->assertDontSee('@kapali');

    expect(pagesCspProblems($response))->toBe([])
        ->and(pagesJsonLd($response)['ContactPage'])->toBe(['@type' => 'ContactPage', 'url' => config('app.url').'/iletisim', 'about' => ['@id' => config('app.url').'/#aykut-tosun']]);

    $this->get('/iletisim')->assertHeader('X-Page-Cache', 'HIT');

    pagesChannel(ContactGroup::Author, ContactChannelType::Telegram, 'Telegram', '@yeni_kanal', 'https://t.me/yeni_kanal');

    $this->get('/iletisim')->assertHeader('X-Page-Cache', 'MISS')
        ->assertSeeInOrder(['data-test="iletisim-aykut"', '<b>YouTube</b>', '<span class="ci tg">', '<b>Telegram</b>', '<small>@yeni_kanal</small>'], false);
})->group('TG-APP-24');

test('uygulama rehberi eski işaretlemeyle ve site.js kancalarıyla çizilir', function (): void {
    Page::factory()->system(PageTemplate::AppGuide)->published()->create();

    $response = $this->get('/uygulama')->assertOk()
        ->assertSee('<title>Telefona Uygulama Olarak Ekleyin | Aykut Tosun</title>', false)
        ->assertSeeInOrder([
            'Ana Sayfa', 'Mobil Uygulama', '<h1>Telefona Uygulama Olarak Ekleyin</h1>',
            '<div class="app-hero">',
            '<p class="note" data-standalone-note hidden><span class="ok">✓ Harika!</span>',
            '<div class="card install-native" data-install-native hidden>', '<h2>Tek dokunuşla yükle</h2>', 'data-install-button', 'Uygulamayı Yükle',
            '<div class="tabs" role="tablist">', 'data-os-tab="ios"', 'iPhone / iPad', 'data-os-tab="android"', 'data-os-tab="desktop"', 'Bilgisayar',
            'data-os-pane="ios"', '<h2>iPhone ve iPad (Safari)</h2>', '<ol class="steps">', '<li>Bu sayfayı <b>Safari</b> ile açın',
            'data-os-pane="android"', '<span class="kbd">Uygulamayı yükle</span>',
            'data-os-pane="desktop"', 'data-test="qr-code"', '<p class="center muted qr-caption">',
            '<div class="note mt"><b>Neden ekleyeyim?</b>', 'data-share-site', 'Bu bağlantıyı paylaş',
            '<div class="phone">', '<em class="me"><img src="/icons/icon-192.png" alt="">A.',
        ], false);

    expect(pagesCspProblems($response))->toBe([])
        ->and(pagesJsonLd($response))->toHaveKeys(['BreadcrumbList'])
        ->and(pagesJsonLd($response))->not->toHaveKey('ContactPage');
});

test('genel sayfa /sayfa/{slug} adresinde içerik bloklarıyla çizilir', function (): void {
    Page::factory()->published()->create(['title' => 'Hakkımızda', 'meta_description' => null]);

    $response = $this->get('/sayfa/hakkimizda')->assertOk()
        ->assertSee('<title>Hakkımızda | Aykut Tosun</title>', false)
        ->assertSee('<meta name="description" content="Tefekkür Denizi İrfan Okulu’nun hikâyesi.">', false)
        ->assertSeeInOrder(['Ana Sayfa', 'Hakkımızda', '<p>Tefekkür Denizi İrfan Okulu’nun hikâyesi.</p>', '<div class="prose mt" data-test="sayfa-metni">', 'İrfan yolculuğu <strong>tefekkür</strong> ile başlar.'], false);

    expect(pagesCspProblems($response))->toBe([]);

    Page::factory()->published()->create(['title' => 'Girişsiz', 'subtitle' => null]);

    $this->get('/sayfa/girissiz')->assertOk()->assertSee('<meta name="description" content="İrfan yolculuğu tefekkür ile başlar.">', false);
});

test('görünmeyen, çöp kutusundaki, olmayan sayfalar ve sistem sayfalarının /sayfa/ karşılığı 404', function (): void {
    Page::factory()->system(PageTemplate::Contact)->published()->create();
    $trashed = Page::factory()->published()->create(['title' => 'Silinen Sayfa']);
    $trashed->delete();
    Page::factory()->create(['title' => 'Taslak Sayfa', 'status' => ContentStatus::Draft]);

    $this->get('/sayfa/silinen-sayfa')->assertNotFound();
    $this->get('/sayfa/taslak-sayfa')->assertNotFound();
    $this->get('/sayfa/olmayan')->assertNotFound();
    $this->get('/sayfa/iletisim')->assertNotFound();
    $this->get('/aykut-tosun')->assertNotFound();
    $this->get('/iletisim')->assertOk();
});

test('eski adresler: sonda eğik çizgili adres 301 ile eğik çizgisize gider', function (string $from, string $to): void {
    Page::factory()->system(PageTemplate::Biography)->published()->create();
    Page::factory()->system(PageTemplate::Tefekkurilik)->published()->create();
    Page::factory()->system(PageTemplate::Contact)->published()->create();
    Page::factory()->system(PageTemplate::AppGuide)->published()->create();
    Page::factory()->published()->create(['title' => 'Hakkımızda']);

    $redirect = pagesRawGet($from);

    expect($redirect->getStatusCode())->toBe(301)
        ->and($redirect->headers->get('Location'))->toBe($to)
        ->and(pagesRawGet($to)->getStatusCode())->toBe(200);
})->with([
    ['/aykut-tosun/', '/aykut-tosun'],
    ['/tefekkurilik/', '/tefekkurilik'],
    ['/iletisim/', '/iletisim'],
    ['/uygulama/', '/uygulama'],
    ['/sayfa/hakkimizda/', '/sayfa/hakkimizda'],
]);

test('önizleme: her şablon ve taslak/çöp kutusundaki sayfa imzalı adresle açılır, noindex; imzasız 403', function (): void {
    $pages = [
        Page::factory()->system(PageTemplate::Biography)->create(),
        Page::factory()->system(PageTemplate::Tefekkurilik)->create(),
        Page::factory()->system(PageTemplate::Contact)->create(['status' => ContentStatus::Archived]),
        Page::factory()->system(PageTemplate::AppGuide)->create(),
        Page::factory()->create(['title' => 'Taslak Genel']),
    ];
    $trashed = Page::factory()->create(['title' => 'Çöpteki Sayfa']);
    $trashed->delete();

    foreach ([...$pages, $trashed] as $page) {
        $url = app(PreviewUrl::class)->generate('sayfa', $page->id);

        $response = $this->get($url)->assertOk()
            ->assertSee('<meta name="robots" content="noindex,follow">', false)
            ->assertSee('<h1>'.e($page->title).'</h1>', false)
            ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

        expect((string) $response->headers->get('Cache-Control'))->toContain('no-store');
    }

    $this->get('/onizleme/sayfa/'.$pages[0]->id)->assertForbidden();
    $this->get(str_replace('/sayfa/'.$pages[0]->id.'?', '/sayfa/'.$pages[1]->id.'?', app(PreviewUrl::class)->generate('sayfa', $pages[0]->id)))->assertForbidden();
    $this->get(app(PreviewUrl::class)->generate('sayfa', 999999))->assertNotFound();
})->group('TG-APP-03');

test('rotalar: sistem adresleri ve /sayfa/ öneki başka bir modül rotasıyla çakışmaz; menüde rota olarak seçilebilir', function (): void {
    $routes = collect(Route::getRoutes()->getRoutes())
        ->filter(static fn (Illuminate\Routing\Route $route): bool => in_array('GET', $route->methods(), true));

    foreach (PageTemplate::cases() as $template) {
        $route = Route::getRoutes()->getByName($template->routeName());

        expect($route?->getControllerClass())->toBeIn([PageController::class, SystemPageController::class]);
    }

    foreach (['aykut-tosun', 'tefekkurilik', 'iletisim', 'uygulama'] as $uri) {
        expect($routes->filter(static fn (Illuminate\Routing\Route $route): bool => $route->uri() === $uri)->count())->toBe(1);
    }

    expect($routes->filter(static fn (Illuminate\Routing\Route $route): bool => str_starts_with($route->uri(), 'sayfa/'))->map->uri()->values()->all())
        ->toBe(['sayfa/{slug}'])
        ->and(app(SiteRoutes::class)->options())->toHaveKeys(['site.biyografi', 'site.tefekkurilik', 'site.iletisim', 'site.uygulama'])
        ->and(Route::getRoutes()->getByName('site.sayfa.onizleme')?->gatherMiddleware())->toContain('web');
});
