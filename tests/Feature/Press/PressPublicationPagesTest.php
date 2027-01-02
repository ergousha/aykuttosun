<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Press\PressMedium;
use App\Domain\Press\PressWorkType;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Publishing\PreviewUrl;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\PressPublication;
use Database\Seeders\Modules\SiteShellSeeder;
use Illuminate\Contracts\Http\Kernel;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Support\Media\CreatesMedia;

function makeVisiblePress(array $attributes = []): PressPublication
{
    return PressPublication::query()->create([
        'title' => 'Tefekkür ve İnsan',
        'medium' => PressMedium::Magazine,
        'publication_name' => 'İrfan Dergisi',
        'published_on' => '2026-09-20',
        'issue_info' => 'Sayı 8, s. 14',
        'work_type' => PressWorkType::Article,
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
        ...$attributes,
    ]);
}

test('Yazılar sayfasındaki Basında Yayımlananlar kartı görünür kayıt sayısını gösterir', function (): void {
    makeVisiblePress(['title' => 'Yayında Dergi']);
    makeVisiblePress(['title' => 'Taslak', 'status' => ContentStatus::Draft, 'published_at' => null]);
    makeVisiblePress(['title' => 'Zamanlanmış', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    makeVisiblePress(['title' => 'Silinen'])->delete();

    $this->get('/yazilar')->assertOk()
        ->assertSee('href="/basinda" data-test="yazilar-basinda"', escape: false)
        ->assertSee('<p>1 çalışma · Dergi ve gazetelerde yayımlanan çalışmalar</p>', escape: false);
});

test('/basinda, /basinda/dergiler ve /basinda/gazeteler sekmeleri yalnızca görünür ve ilgili kayıtları listeler', function (): void {
    Storage::fake('media', ['url' => '/media']);
    $magazine = makeVisiblePress([
        'title' => 'Dergideki Makale',
        'medium' => PressMedium::Magazine,
        'publication_name' => 'Kültür Dergisi',
        'work_type' => PressWorkType::Article,
        'external_url' => 'https://example.org/dergi',
    ]);
    $magazine->syncMedia(MediaRole::Cover, CreatesMedia::make(MediaType::Image));
    $magazine->syncMedia(MediaRole::Pdf, CreatesMedia::make(MediaType::Pdf));

    $newspaper = makeVisiblePress([
        'title' => 'Gazetedeki Röportaj',
        'medium' => PressMedium::Newspaper,
        'publication_name' => 'Şehir Gazetesi',
        'work_type' => PressWorkType::Interview,
    ]);

    makeVisiblePress(['title' => 'Taslak Kayıt', 'status' => ContentStatus::Draft, 'published_at' => null]);

    $this->get('/basinda')->assertOk()
        ->assertSee('data-test="basinda-sekmeler"', false)
        ->assertSee('Dergideki Makale')
        ->assertSee('Gazetedeki Röportaj')
        ->assertSee('Kültür Dergisi')
        ->assertSee('Şehir Gazetesi')
        ->assertDontSee('Taslak Kayıt');

    $this->get('/basinda/dergiler')->assertOk()
        ->assertSee('Dergideki Makale')
        ->assertDontSee('Gazetedeki Röportaj');

    $this->get('/basinda/gazeteler')->assertOk()
        ->assertSee('Gazetedeki Röportaj')
        ->assertDontSee('Dergideki Makale');
});

test('boş listelerde her sekme kendi boş durum iletisini gösterir', function (): void {
    $this->get('/basinda')->assertOk()->assertSee(PressMedium::ALL_EMPTY_TEXT);
    $this->get('/basinda/dergiler')->assertOk()->assertSee(PressMedium::Magazine->emptyText());
    $this->get('/basinda/gazeteler')->assertOk()->assertSee(PressMedium::Newspaper->emptyText());
});

test('/basinda/{slug} detay sayfası künye, görsel, metin, içindekiler, PDF, güvenli dış bağlantı ve komşuları gösterir', function (): void {
    Storage::fake('media', ['url' => '/media']);
    $older = makeVisiblePress([
        'title' => 'Önceki Dergi Yazısı',
        'published_on' => '2026-08-01',
    ]);
    $current = makeVisiblePress([
        'title' => 'Gönül Dünyamız',
        'publication_name' => 'Hikmet Dergisi',
        'issue_info' => 'Sayı 19, s. 42',
        'work_type' => PressWorkType::Essay,
        'external_url' => 'https://example.org/gonul-dunyamiz',
        'published_on' => '2026-09-10',
        'body' => [
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Birinci Bölüm']],
            ['type' => 'paragraph', 'data' => ['text' => 'Gönül aynası üzerine ilk paragraf.']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'İkinci Bölüm']],
            ['type' => 'paragraph', 'data' => ['text' => 'Tefekkür ve teslimiyet.']],
        ],
    ]);
    $newer = makeVisiblePress([
        'title' => 'Sonraki Dergi Yazısı',
        'published_on' => '2026-10-05',
    ]);

    $cover = CreatesMedia::make(MediaType::Image);
    $pdf = CreatesMedia::make(MediaType::Pdf);
    $current->syncMedia(MediaRole::Cover, $cover);
    $current->syncMedia(MediaRole::Pdf, $pdf);

    $this->get($current->path())->assertOk()
        ->assertSee('<h1>Gönül Dünyamız</h1>', escape: false)
        ->assertSee('data-test="basinda-kunye"', false)
        ->assertSee('Hikmet Dergisi')
        ->assertSee('Sayı 19, s. 42')
        ->assertSee('Deneme')
        ->assertSee('data-test="basinda-gorsel"', false)
        ->assertSee('data-test="icindekiler"', false)
        ->assertSee('Gönül aynası üzerine ilk paragraf.')
        ->assertSee('data-test="pdf-indir"', false)
        ->assertSee('href="https://example.org/gonul-dunyamiz"', escape: false)
        ->assertSee('data-test="basinda-orijinal-baglanti"', false)
        ->assertSee($newer->path())
        ->assertSee($older->path());
})->group('TG-APP-12', 'TG-SEC-08');

test('yalnızca kupür görseli veya açıklama ile eklenen metinsiz kayıt temiz görüntülenir ve güvensiz URL çizilmez', function (): void {
    $record = makeVisiblePress([
        'title' => 'Gazete Kupürü',
        'medium' => PressMedium::Newspaper,
        'publication_name' => 'Gündem Gazetesi',
        'excerpt' => 'Kısa kupür notu.',
        'external_url' => 'javascript:alert(1)',
        'body' => null,
    ]);

    $this->get($record->path())->assertOk()
        ->assertSee('Gazete Kupürü')
        ->assertSee('Kısa kupür notu.')
        ->assertDontSee('data-test="basinda-metin"', false)
        ->assertDontSee('data-test="basinda-orijinal-baglanti"', false)
        ->assertDontSee('javascript:alert(1)');
})->group('TG-SEC-08');

test('taslak, zamanlanmış, arşiv ve çöp kutusundaki kayıt 404 döner; imzalı önizleme noindex ile açar', function (): void {
    $draft = makeVisiblePress(['title' => 'Taslak Yayın', 'status' => ContentStatus::Draft, 'published_at' => null]);
    $scheduled = makeVisiblePress(['title' => 'Yarınki Yayın', 'status' => ContentStatus::Scheduled, 'published_at' => Carbon::now()->addDay()]);
    $archived = makeVisiblePress(['title' => 'Arşiv Yayın', 'status' => ContentStatus::Archived]);
    $trashed = makeVisiblePress(['title' => 'Silinen Yayın']);
    $trashed->delete();

    foreach ([$draft, $scheduled, $archived, $trashed] as $hidden) {
        $this->get($hidden->path())->assertNotFound();
    }

    $previewUrl = app(PreviewUrl::class)->generate(ContentType::Basinda->value, $draft->id);

    $this->get($previewUrl)->assertOk()
        ->assertSee('<h1>Taslak Yayın</h1>', escape: false)
        ->assertSee('<meta name="robots" content="noindex,follow">', escape: false)
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');

    $this->get('/onizleme/basinda/'.$draft->id)->assertForbidden();
    $this->get(app(PreviewUrl::class)->generate(ContentType::Basinda->value, 999999))->assertNotFound();
})->group('TG-APP-03', 'TG-APP-02');

test('sondaki eğik çizgi 301 ile kanonik adrese yönlenir', function (string $from, string $to): void {
    $record = makeVisiblePress(['title' => 'Basın Yazısı']);
    $from = str_replace('{slug}', $record->slug, $from);
    $to = str_replace('{slug}', $record->slug, $to);

    $response = app(Kernel::class)->handle(Request::create('http://localhost'.$from));

    expect($response->getStatusCode())->toBe(301)
        ->and($response->headers->get('Location'))->toBe($to);
})->with([
    ['/basinda/', '/basinda'],
    ['/basinda/dergiler/', '/basinda/dergiler'],
    ['/basinda/gazeteler/', '/basinda/gazeteler'],
    ['/basinda/{slug}/', '/basinda/{slug}'],
]);

test('menü migration\'ı var olan veritabanında Yazılar menülerini günceller ve geri alır', function (): void {
    $this->seed(SiteShellSeeder::class);

    // Eski durumu simüle et: /basinda kaldırılsın
    $drawerId = Menu::query()->where('location', 'drawer')->value('id');
    MenuItem::query()->where('menu_id', $drawerId)->where('route_name', 'site.basinda')->delete();

    foreach (['header', 'tabbar'] as $location) {
        $menuId = Menu::query()->where('location', $location)->value('id');
        $item = MenuItem::query()->where('menu_id', $menuId)->where('route_name', 'site.yazilar')->firstOrFail();
        $item->update(['match_paths' => array_values(array_diff($item->match_paths ?? [], ['/basinda']))]);
    }

    $migration = require database_path('migrations/2027_01_02_100010_add_basinda_to_site_menus.php');
    $migration->up();
    $migration->up(); // idempotent

    expect(MenuItem::query()->where('menu_id', $drawerId)->where('route_name', 'site.basinda')->count())->toBe(1);

    foreach (['header', 'tabbar'] as $location) {
        $menuId = Menu::query()->where('location', $location)->value('id');
        $paths = DB::table('menu_items')->where('menu_id', $menuId)->where('route_name', 'site.yazilar')->value('match_paths');
        expect(json_decode((string) $paths, true))->toContain('/basinda');
    }

    $migration->down();

    expect(MenuItem::query()->where('menu_id', $drawerId)->where('route_name', 'site.basinda')->count())->toBe(0);

    foreach (['header', 'tabbar'] as $location) {
        $menuId = Menu::query()->where('location', $location)->value('id');
        $paths = DB::table('menu_items')->where('menu_id', $menuId)->where('route_name', 'site.yazilar')->value('match_paths');
        expect(json_decode((string) $paths, true))->not->toContain('/basinda');
    }
})->group('TG-DB-02', 'TG-DB-03', 'TG-APP-20');
