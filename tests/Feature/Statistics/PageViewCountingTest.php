<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Pages\PageTemplate;
use App\Domain\Publishing\ContentStatus;
use App\Http\Middleware\CachePublicPage;
use App\Http\Middleware\CountPageView;
use App\Models\ContentStat;
use App\Models\Page;
use App\Support\Statistics\ContentStatsRecorder;
use App\Support\Statistics\PageViewSubjects;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Routing\Route;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route as RouteFacade;
use Tests\Support\Content\ContentFixtures;

/*
| Sayfa görüntüleme sayacı (TG-APP-25, plan §4.7, docs/kararlar.md K-D3-01): içerik + gün toplamı, önbellekten
| sunulan sayfada da; IP, çerez, kullanıcı aracısı saklanmaz; botlar ve önceden getirme sayılmaz.
*/

const BROWSER = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/131.0.0.0 Safari/537.36';

function views(ContentType $type, int $id): int
{
    return (int) ContentStat::query()->where('content_type', $type->value)->where('content_id', $id)->sum('views');
}

test('içerik sayfası önbellekten sunulsa da (HIT) her açılışta sayılır', function (): void {
    $article = ContentFixtures::make(ContentType::Makale, 'Sabır Üzerine');

    $this->withHeader('User-Agent', BROWSER)->get('/makale/'.$article->slug)->assertOk()->assertHeader('X-Page-Cache', 'MISS');
    $this->withHeader('User-Agent', BROWSER)->get('/makale/'.$article->slug)->assertOk()->assertHeader('X-Page-Cache', 'HIT');
    $hit = $this->withHeader('User-Agent', BROWSER)->get('/makale/'.$article->slug)->assertOk()->assertHeader('X-Page-Cache', 'HIT');

    // Gövde uzunluğu bildirilir: sayma bağlantıyı açık tutan sunucuda da ziyaretçi son baytta tamamlar.
    expect($hit->headers->get('Content-Length'))->toBe((string) strlen((string) $hit->getContent()));

    $row = ContentStat::query()->sole();

    expect(views(ContentType::Makale, $article->id))->toBe(3)
        ->and($row->day->toDateString())->toBe(Carbon::now('Europe/Istanbul')->toDateString())
        ->and($row->listens)->toBe(0)
        ->and($row->likes)->toBe(0)
        // Kişisel veri kolonu yok (IP, çerez, kullanıcı aracısı).
        ->and(array_keys($row->getAttributes()))->toBe(['id', 'content_type', 'content_id', 'day', 'views', 'listens', 'likes']);
})->group('TG-APP-25', 'TG-APP-24');

test('sayaç çerez yazmaz, oturum açmaz; sayaç CachePublicPage\'in önündedir', function (): void {
    $poem = ContentFixtures::make(ContentType::Siir, 'Hâl Dili');

    $response = $this->withHeader('User-Agent', BROWSER)->get('/siir/'.$poem->slug)->assertOk();

    expect($response->headers->getCookies())->toBe([])
        ->and(views(ContentType::Siir, $poem->id))->toBe(1);

    $group = app('router')->getMiddlewareGroups()['site'];

    expect(array_search(CountPageView::class, $group, true))->toBeLessThan(array_search(CachePublicPage::class, $group, true));
})->group('TG-APP-25');

test('her içerik sayfası türü kendi kaydına sayılır', function (ContentType $type, string $prefix): void {
    $record = ContentFixtures::make($type, 'Okunan '.$type->label());

    $this->withHeader('User-Agent', BROWSER)->get($prefix.$record->getAttribute('slug'))->assertOk();

    expect(views($type, (int) $record->getKey()))->toBe(1);
})->with([
    [ContentType::Makale, '/makale/'],
    [ContentType::Deneme, '/deneme/'],
    [ContentType::Siir, '/siir/'],
    [ContentType::Eser, '/risale/'],
    [ContentType::Sohbet, '/sohbet/'],
    [ContentType::Sayfa, '/sayfa/'],
    [ContentType::Etkinlik, '/etkinlik/'],
])->group('TG-APP-25');

test('ikincil külliyat serisi sekmesi kendi kaydına sayılır; /kitaplar kök listesi sayılmaz', function (): void {
    ContentFixtures::make(ContentType::KulliyatSerisi, 'İrfan Risaleleri');
    $second = ContentFixtures::make(ContentType::KulliyatSerisi, 'İlmî ve Tasavvufî Eserler');

    $this->withHeader('User-Agent', BROWSER)->get('/kitaplar')->assertOk();
    $this->withHeader('User-Agent', BROWSER)->get('/kitaplar/'.$second->slug)->assertOk();

    expect(views(ContentType::KulliyatSerisi, (int) $second->id))->toBe(1)
        ->and(ContentStat::query()->count())->toBe(1);
})->group('TG-APP-25');

test('sistem sayfaları (biyografi, Tefekkürîlik, iletişim, uygulama) sayfa kaydına sayılır', function (): void {
    $biography = Page::query()->create([
        'template' => PageTemplate::Biography,
        'title' => 'Aykut Tosun',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
    ]);
    $tefekkurilik = Page::factory()->system(PageTemplate::Tefekkurilik)->published()->create();
    $tefekkurilikAlt = Page::factory()->published()->create([
        'template' => PageTemplate::TefekkurilikAlt,
        'title' => 'Tefekkür Denizi İrfân Okulu',
        'slug' => 'tefekkur-denizi-irfan-okulu',
    ]);

    $this->withHeader('User-Agent', BROWSER)->get('/aykut-tosun')->assertOk();
    $this->withHeader('User-Agent', BROWSER)->get('/tefekkurilik')->assertOk();
    $this->withHeader('User-Agent', BROWSER)->get('/tefekkurilik/tefekkur-denizi-irfan-okulu')->assertOk();

    expect(views(ContentType::Sayfa, $biography->id))->toBe(1)
        ->and(views(ContentType::Sayfa, $tefekkurilik->id))->toBe(1)
        ->and(views(ContentType::Sayfa, $tefekkurilikAlt->id))->toBe(1);
})->group('TG-APP-25');

test('botlar, önceden getirme, HEAD, 404 ve listeler sayılmaz', function (): void {
    $article = ContentFixtures::make(ContentType::Makale, 'Tevekkül');
    $path = '/makale/'.$article->slug;

    $this->withHeader('User-Agent', 'Mozilla/5.0 (compatible; Googlebot/2.1; +http://www.google.com/bot.html)')->get($path)->assertOk();
    $this->withHeader('User-Agent', 'curl/8.5.0')->get($path)->assertOk();
    $this->withHeaders(['User-Agent' => BROWSER, 'Sec-Purpose' => 'prefetch'])->get($path)->assertOk();
    $this->withHeader('User-Agent', BROWSER)->call('HEAD', $path);
    $this->withHeader('User-Agent', BROWSER)->get('/makale/olmayan-yazi')->assertNotFound();
    $this->withHeader('User-Agent', BROWSER)->get('/makaleler')->assertOk();
    $this->withHeader('User-Agent', BROWSER)->get('/')->assertOk();

    expect(ContentStat::query()->count())->toBe(0);
})->group('TG-APP-25');

test('taslak veya çöp kutusundaki içerik (404) sayılmaz', function (): void {
    $draft = ContentFixtures::make(ContentType::Makale, 'Taslak Yazı', attributes: ['status' => ContentStatus::Draft]);
    $trashed = ContentFixtures::make(ContentType::Makale, 'Silinen Yazı');
    $trashed->delete();

    $this->withHeader('User-Agent', BROWSER)->get('/makale/'.$draft->slug)->assertNotFound();
    $this->withHeader('User-Agent', BROWSER)->get('/makale/'.$trashed->slug)->assertNotFound();

    expect(ContentStat::query()->count())->toBe(0);
})->group('TG-APP-25');

test('sayaç hatası ziyaretçiyi etkilemez', function (): void {
    $article = ContentFixtures::make(ContentType::Makale, 'Hata Olsa da');
    $broken = Mockery::mock(ConnectionInterface::class);
    $broken->shouldReceive('table')->andThrow(new RuntimeException('veritabanı yok'));
    app()->instance(ContentStatsRecorder::class, new ContentStatsRecorder($broken));

    $this->withHeader('User-Agent', BROWSER)->get('/makale/'.$article->slug)->assertOk()->assertSee('Hata Olsa da');
})->group('TG-APP-25');

test('kısa ad → kimlik eşlemesi önbellekte; içerik kaydedilince yenilenir', function (): void {
    $article = ContentFixtures::make(ContentType::Makale, 'Önbellekli Eşleme');

    DB::enableQueryLog();
    $this->withHeader('User-Agent', BROWSER)->get('/makale/'.$article->slug)->assertOk();
    $this->withHeader('User-Agent', BROWSER)->get('/makale/'.$article->slug)->assertHeader('X-Page-Cache', 'HIT');
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();

    // İkinci (HIT) istekte yalnızca sayaç yazılır: kısa ad sorgusu bir kez çalışır.
    expect($queries->filter(fn (string $sql): bool => str_contains($sql, 'from `articles`') && str_contains($sql, '`slug` = ?') && str_contains($sql, 'select `id`'))->count())->toBe(1)
        ->and($queries->filter(fn (string $sql): bool => str_contains($sql, 'insert into `content_stats_daily`'))->count())->toBe(2);

    // İçerik kaydedilince sürüm artar: eşleme yeniden kurulur, sayım aynı kayda gider.
    $article->update(['title' => 'Önbellekli Eşleme (düzeltildi)']);
    DB::flushQueryLog();
    DB::enableQueryLog();
    $this->withHeader('User-Agent', BROWSER)->get('/makale/'.$article->slug)->assertOk()->assertHeader('X-Page-Cache', 'MISS');
    $requeried = collect(DB::getQueryLog())->pluck('query')->filter(fn (string $sql): bool => str_contains($sql, 'select `id` from `articles`'));
    DB::disableQueryLog();

    expect($requeried)->toHaveCount(1)
        ->and(views(ContentType::Makale, $article->id))->toBe(3);
})->group('TG-APP-25', 'TG-APP-24');

test('{slug} parametreli her ziyaretçi içerik rotası okunma sayacına bağlıdır', function (): void {
    $routes = collect(RouteFacade::getRoutes()->getRoutes())
        ->filter(fn (Route $route): bool => in_array('GET', $route->methods(), true)
            && in_array('site', $route->gatherMiddleware(), true)
            && in_array('slug', $route->parameterNames(), true));

    expect($routes)->not->toBeEmpty();

    foreach ($routes as $route) {
        expect(PageViewSubjects::SLUG_ROUTES)->toHaveKey((string) $route->getName());
    }

    foreach (PageTemplate::systemCases() as $template) {
        expect(PageViewSubjects::routeNames())->toContain($template->routeName());
    }
})->group('TG-APP-25');

test('okunma ve dinleme aynı gün satırında toplanır; gün İstanbul saatine göre', function (): void {
    $recorder = app(ContentStatsRecorder::class);

    $recorder->recordView(ContentType::Makale, 7, Carbon::parse('2026-11-24 20:59:00', 'UTC'));
    $recorder->recordView(ContentType::Makale, 7, Carbon::parse('2026-11-24 21:01:00', 'UTC'));
    $recorder->recordListen(ContentType::Makale, 7, Carbon::parse('2026-11-25 08:00:00', 'UTC'));
    $recorder->recordView(ContentType::Makale, 0);

    expect(ContentStat::query()->orderBy('day')->get()->map(fn (ContentStat $row): array => [$row->day->toDateString(), $row->views, $row->listens])->all())
        ->toBe([['2026-11-24', 1, 0], ['2026-11-25', 1, 1]]);
})->group('TG-APP-25');
