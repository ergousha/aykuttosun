<?php

declare(strict_types=1);

use App\Domain\Pages\PageTemplate;
use App\Domain\Pages\TefekkurilikPage;
use App\Domain\Publishing\ContentStatus;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Domain\Site\MenuLinkType;
use App\Domain\Site\MenuLocation;
use App\Domain\Site\SiteIcon;
use App\Models\BookSeries;
use App\Models\ContactChannel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Page;
use App\Models\TalkSeries;
use App\Support\Site\SiteShell;
use Database\Seeders\Modules\PageSeeder;
use Database\Seeders\Modules\SiteShellSeeder;

beforeEach(function (): void {
    config(['page-cache.enabled' => false]);
    $this->seed(SiteShellSeeder::class);
});

function siteHtml(string $path = '/'): string
{
    return (string) test()->get($path)->assertOk()->getContent();
}

/**
 * @return list<string> belirtilen data-test değerli bağlantıların metinleri
 */
function linkTexts(string $html, string $dataTest): array
{
    preg_match_all('/<a [^>]*data-test="'.preg_quote($dataTest, '/').'"[^>]*>([^<]*)</', $html, $matches);

    return array_map(static fn (string $text): string => html_entity_decode(trim($text)), $matches[1]);
}

test('düzen eski sitenin kabuğunu çizer: üst menü, yan menü, alt çubuk, sayfa altı', function (): void {
    $html = siteHtml();
    $drawer = linkTexts($html, 'drawer-link');

    expect(linkTexts($html, 'nav-header-link'))->toBe(['Ana Sayfa', 'Aykut Tosun', 'Tefekkürîlik', 'Sohbetler', 'Etkinlikler', 'Kitaplar', 'Yazılar', 'Sözler', 'İletişim'])
        ->and(linkTexts($html, 'footer-link'))->toBe(['Etkinlikler', 'İletişim', 'Mobil Uygulama', 'Sitede Ara'])
        ->and($drawer)->toContain('Mesnevî-i Şerîf Sohbetleri', 'İrfan Risaleleri', 'İlmî ve Tasavvufî Eserler', 'Makaleler', 'Podcastler', 'Şiirler', 'Nutuklar ve Hikmetler Divânı')
        ->and(array_slice($drawer, 0, 3))->toBe(['Ana Sayfa', 'Aykut Tosun', 'Tefekkürîlik']);

    expect($html)
        ->toContain('<p class="drawer-group">Sohbetler</p>')
        ->toContain('<p class="drawer-group">Kitaplar</p>')
        ->toContain('<p class="drawer-group">Şiirler</p>')
        ->toContain('class="sub"')
        ->toContain('<header class="topbar" id="topbar" data-test="site-baslik">')
        ->toContain('<nav class="tabbar" aria-label="Hızlı erişim" data-test="tabbar">')
        ->toContain('<span>Sözler</span>')
        ->toContain('<link rel="manifest" href="/manifest.webmanifest">')
        ->toContain('<meta name="td-theme-default" content="system">');
})->group('TG-APP-20');

test('etkin menü öğesi isteğin yoluna göre işaretlenir', function (): void {
    $html = siteHtml('/cevrimdisi');
    expect($html)->not->toMatch('/class="on"[^>]*data-test="nav-header-link">Ana Sayfa/');

    $home = siteHtml('/');
    expect($home)->toMatch('/<a href="\/" class="on"\s+aria-current="page"\s+data-test="nav-header-link">Ana Sayfa<\/a>/');
})->group('TG-APP-20');

test('menü öğesi alt yollarda ve ek eşleşme yollarında etkin sayılır', function (): void {
    $menu = Menu::query()->where('location', MenuLocation::Header->value)->firstOrFail();
    $menu->items()->delete();
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Yazılar', 'url' => '/cevrimdisi-degil', 'match_paths' => ['/cevrimdisi']]);
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Kök', 'url' => '/']);

    $html = siteHtml('/cevrimdisi');

    expect($html)->toMatch('/class="on"\s+data-test="nav-header-link">Yazılar/')
        ->and($html)->not->toMatch('/class="on"[^>]*>Kök/');
})->group('TG-APP-20');

test('kapalı, güvensiz adresli ve rotası olmayan öğeler gösterilmez', function (): void {
    $menu = Menu::query()->where('location', MenuLocation::Footer->value)->firstOrFail();
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Kapalı', 'url' => '/kapali', 'is_active' => false]);
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Zararlı', 'url' => 'javascript:alert(1)']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Protokolsüz', 'url' => '//kotu.example']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Yok', 'link_type' => MenuLinkType::Route, 'route_name' => 'boyle.bir.rota.yok']);
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => 'Dış', 'url' => 'https://www.tefekkurdenizi.com/', 'opens_in_new_tab' => true]);

    $html = siteHtml();

    expect(linkTexts($html, 'footer-link'))->toBe(['Etkinlikler', 'İletişim', 'Mobil Uygulama', 'Sitede Ara', 'Dış'])
        ->and($html)->not->toContain('javascript:')
        ->and($html)->toMatch('#href="https://www.tefekkurdenizi.com/"\s+target="_blank" rel="noopener"#');
})->group('TG-APP-20', 'TG-SEC-08');

test('alt öğesi kalmamış grup başlığı ve alt çubukta dördüncüden sonraki öğeler gösterilmez', function (): void {
    $drawer = Menu::query()->where('location', MenuLocation::Drawer->value)->firstOrFail();
    $group = MenuItem::query()->where('menu_id', $drawer->id)->where('label', 'Yazılar')->firstOrFail();
    MenuItem::query()->where('parent_id', $group->id)->update(['is_active' => false]);

    $tabbar = Menu::query()->where('location', MenuLocation::Tabbar->value)->firstOrFail();
    MenuItem::query()->create(['menu_id' => $tabbar->id, 'label' => 'Beşinci', 'url' => '/besinci', 'sort_order' => 99]);

    $html = siteHtml();

    expect($html)->not->toContain('<p class="drawer-group">Yazılar</p>')
        ->and(substr_count($html, 'data-test="tabbar-link"'))->toBe(4)
        ->and($html)->not->toContain('Beşinci');
})->group('TG-APP-20');

test('alt öğe menü kimliğini üst öğeden alır', function (): void {
    $drawer = Menu::query()->where('location', MenuLocation::Drawer->value)->firstOrFail();
    $header = Menu::query()->where('location', MenuLocation::Header->value)->firstOrFail();
    $group = MenuItem::query()->where('menu_id', $drawer->id)->where('link_type', MenuLinkType::Group->value)->firstOrFail();

    $child = MenuItem::query()->create(['menu_id' => $header->id, 'parent_id' => $group->id, 'label' => 'Alt', 'url' => '/alt']);

    expect($child->menu_id)->toBe($drawer->id);
})->group('TG-APP-20');

test('sayfa altı özdeyiş, telif metni ve kanalları ayarlardan gelir', function (): void {
    settings()->set(SiteShell::MOTTO, 'Yeni özdeyiş');
    settings()->set(SiteShell::MOTTO_SIGNATURE, 'İmza');
    settings()->set(SiteShell::COPYRIGHT, 'Telif metni.');
    settings()->set(SiteShell::FOOTER_NOTE, 'Ek not');
    ContactChannel::query()->create(['group' => ContactGroup::Author, 'type' => ContactChannelType::YouTube, 'label' => 'YouTube', 'url' => 'https://www.youtube.com/@ornek', 'show_in_footer' => true]);
    ContactChannel::query()->create(['group' => ContactGroup::Author, 'type' => ContactChannelType::Email, 'label' => 'E-posta', 'handle' => 'ornek@example.com', 'show_in_footer' => true]);
    ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::Instagram, 'label' => 'Gizli', 'url' => 'https://instagram.com/x', 'show_in_footer' => false]);
    ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::Instagram, 'label' => 'Pasif', 'url' => 'https://instagram.com/y', 'show_in_footer' => true, 'is_active' => false]);

    $html = siteHtml();

    expect($html)
        ->toContain('“Yeni özdeyiş” — İmza')
        ->toContain('Telif metni.')
        ->toContain('<p class="f-note">Ek not</p>')
        ->toMatch('#href="https://www.youtube.com/@ornek"\s+target="_blank" rel="noopener"#')
        ->toMatch('#href="mailto:ornek@example.com"\s+data-test="footer-channel"#')
        ->not->toContain('Gizli')
        ->not->toContain('Pasif');
})->group('TG-APP-20');

test('ayar ve menü metinleri kaçışlanır (XSS yok)', function (): void {
    $payload = '<script>alert("x")</script><img src=x onerror=alert(1)>';
    settings()->set(SiteShell::MOTTO, $payload);
    settings()->set(SiteShell::SITE_NAME, 'Ad "><svg onload=alert(1)>');
    $menu = Menu::query()->where('location', MenuLocation::Header->value)->firstOrFail();
    MenuItem::query()->create(['menu_id' => $menu->id, 'label' => $payload, 'url' => '/x"><script>alert(2)</script>']);

    $html = siteHtml();

    expect($html)
        ->not->toContain('<script>alert')
        ->not->toContain('<img src=x')
        ->not->toContain('<svg onload')
        ->toContain('&lt;script&gt;alert(&quot;x&quot;)&lt;/script&gt;')
        ->toContain('href="/x&quot;&gt;&lt;script&gt;alert(2)&lt;/script&gt;"');
})->group('TG-SEC-08');

test('her satır içi betik nonce taşır; satır içi olay işleyicisi ve style özniteliği yoktur', function (string $path): void {
    $html = (string) $this->get($path)->getContent();

    preg_match_all('/<script\b[^>]*>/i', $html, $scripts);
    expect($scripts[0])->not->toBeEmpty();

    foreach ($scripts[0] as $tag) {
        if (str_contains($tag, ' src=')) {
            continue;
        }
        expect($tag)->toContain('nonce="'.csp_nonce().'"');
    }

    expect($html)->not->toMatch('/\son[a-z]+\s*=/i')
        ->and($html)->not->toMatch('/<[^>]+\sstyle\s*=/i')
        ->and($html)->not->toContain('<style');
})->with(['/', '/cevrimdisi', '/olmayan-sayfa'])->group('TG-SEC-08');

test('etkileşimli öğelerin hepsi data-test taşır', function (): void {
    $html = siteHtml();

    preg_match_all('/<(a|button|input|select|textarea)\b[^>]*>/i', $html, $elements);

    $missing = array_values(array_filter($elements[0], static fn (string $tag): bool => ! str_contains($tag, 'data-test=')));

    expect($missing)->toBe([]);
})->group('TG-TST-04');

test('senaryoların anlaştığı kabuk data-test adları vardır', function (): void {
    $html = siteHtml();

    // tests/senaryolar/README.md "Anlaşılan data-test adları" ve tests/senaryolar/adimlar/kabuk.js.
    expect($html)->toContain('<header class="topbar" id="topbar" data-test="site-baslik">')
        ->toContain('data-test="site-menu"')
        ->toMatch('/<button[^>]*data-theme-toggle[^>]*data-test="tema-dugmesi"/')
        ->toContain('<footer class="footer" data-test="site-alt-bilgi">');
})->group('TG-TST-04');

test('baş etiketleri: başlık, açıklama, canonical, Open Graph ve JSON-LD', function (): void {
    $html = siteHtml('/');

    expect($html)
        ->toContain('<title>Aykut Tosun | Tasavvuf, İrfan ve Mesnevî Sohbetleri</title>')
        ->toContain('<link rel="canonical" href="'.rtrim((string) config('app.url'), '/').'/">')
        ->toContain('<meta property="og:image" content="'.rtrim((string) config('app.url'), '/').'/icons/og-image.png">')
        ->toContain('<meta name="twitter:card" content="summary_large_image">')
        ->toContain('<script type="application/ld+json" nonce="')
        ->toContain('"@type":"WebSite"');

    $offline = siteHtml('/cevrimdisi');
    expect($offline)->toContain('<title>Çevrimdışı | Aykut Tosun</title>')
        ->toContain('<meta name="robots" content="noindex,follow">');
})->group('TG-APP-20');

test('varsayılan tema ve logo ayarlardan gelir', function (): void {
    settings()->set(SiteShell::DEFAULT_THEME, 'dark');
    settings()->set(SiteShell::LOGO_HEADER, '/brand/svg/aykut-tosun-yatay-beyaz.svg');

    $html = siteHtml();

    expect($html)->toContain('<meta name="td-theme-default" content="dark">')
        ->toContain('src="/brand/svg/aykut-tosun-yatay-beyaz.svg"')
        ->not->toContain('width="1173"');
})->group('TG-APP-20');

test('veritabanına erişilemezse kabuk varsayılanlarla çizilir', function (): void {
    config([
        'database.connections.kapali' => [...config('database.connections.mariadb'), 'database' => 'olmayan_veritabani_b3'],
        'database.default' => 'kapali',
    ]);
    settings()->flush();

    try {
        $shell = app(SiteShell::class);

        expect($shell->siteName())->toBe('Aykut Tosun')
            ->and($shell->menu(MenuLocation::Header))->toBe([])
            ->and($shell->footerChannels())->toBe([]);
    } finally {
        config(['database.default' => 'mariadb']);
        DB::purge('kapali');
    }
})->group('TG-SEC-18');

test('ana sayfa "Sohbetleri İzle" düğmesi eski sitedeki çerçevesiz oynat üçgenini kullanır', function (): void {
    $html = (string) $this->get('/')->assertOk()->getContent();

    expect($html)->toMatch('#data-test="vitrin-dugmesi">\s*<svg viewBox="0 0 24 24" aria-hidden="true" focusable="false"><path d="M7 4v16l13-8z"/></svg>\s*Sohbetleri İzle#');
})->group('TG-TST-10');

test('görünmeyen içeriğe giden menü öğesi gösterilmez: taslağa alınan sohbet serisi ve sistem sayfası', function (): void {
    $series = TalkSeries::query()->create(['title' => 'Mesnevî-i Şerîf Sohbetleri', 'slug' => 'mesnevi', 'status' => ContentStatus::Published]);
    $biography = Page::query()->where('template', PageTemplate::Biography->value)->first()
        ?? Page::query()->create(['template' => PageTemplate::Biography->value, 'title' => 'Aykut Tosun', 'status' => ContentStatus::Published]);
    $biography->update(['status' => ContentStatus::Published]);

    expect(linkTexts(siteHtml(), 'drawer-link'))->toContain('Mesnevî-i Şerîf Sohbetleri', 'İrfan Sohbetleri', 'Aykut Tosun')
        ->and(linkTexts(siteHtml(), 'nav-header-link'))->toContain('Aykut Tosun');

    $series->update(['status' => ContentStatus::Draft]);
    $biography->update(['status' => ContentStatus::Draft]);
    $html = siteHtml();

    expect($this->get('/sohbet/mesnevi')->status())->toBe(404)
        ->and($html)->not->toContain('href="/sohbet/mesnevi"')
        ->and(linkTexts($html, 'drawer-link'))->not->toContain('Mesnevî-i Şerîf Sohbetleri')->not->toContain('Aykut Tosun')
        // Kaydı hiç olmayan seri adresi olduğu gibi kalır (menü içerikten önce kurulabilir).
        ->toContain('İrfan Sohbetleri')
        ->and(linkTexts($html, 'nav-header-link'))->not->toContain('Aykut Tosun');

    $series->delete();

    expect(siteHtml())->not->toContain('href="/sohbet/mesnevi"');

    $series->restore();
    $series->update(['status' => ContentStatus::Published]);

    expect(linkTexts(siteHtml(), 'drawer-link'))->toContain('Mesnevî-i Şerîf Sohbetleri');
})->group('TG-APP-02', 'TG-APP-20', 'TG-TST-10');

test('üretim manifesti varken yalnızca latin yazı tipleri CSS sonrasında önceden yüklenir ve kurulum toast görseli tembeldir', function (): void {
    $this->withVite();
    $dir = sys_get_temp_dir().'/td-public-'.bin2hex(random_bytes(4));
    mkdir($dir.'/build', 0755, true);
    file_put_contents($dir.'/build/manifest.json', json_encode([
        'resources/css/site.css' => ['file' => 'assets/site.css', 'src' => 'resources/css/site.css', 'isEntry' => true],
        'resources/css/site-extra.css' => ['file' => 'assets/site-extra.css', 'src' => 'resources/css/site-extra.css', 'isEntry' => true],
        'resources/js/site.js' => ['file' => 'assets/site.js', 'src' => 'resources/js/site.js', 'isEntry' => true],
        'resources/fonts/source-sans-3-normal-latin.woff2' => ['file' => 'assets/sans-latin.woff2'],
        'resources/fonts/source-sans-3-normal-latin-ext.woff2' => ['file' => 'assets/sans-latin-ext.woff2'],
        'resources/fonts/cormorant-garamond-normal-latin.woff2' => ['file' => 'assets/serif-latin.woff2'],
        'resources/fonts/cormorant-garamond-normal-latin-ext.woff2' => ['file' => 'assets/serif-latin-ext.woff2'],
    ], JSON_THROW_ON_ERROR));

    $original = public_path();
    app()->usePublicPath($dir);

    try {
        $html = siteHtml();
    } finally {
        app()->usePublicPath($original);
        @unlink($dir.'/build/manifest.json');
        @rmdir($dir.'/build');
        @rmdir($dir);
    }

    $cssPos = strpos($html, '/build/assets/site-extra.css');
    $fontPos = strpos($html, 'assets/sans-latin.woff2');

    expect($html)
        ->toContain('href="/build/assets/sans-latin.woff2" as="font" type="font/woff2" crossorigin')
        ->toContain('href="/build/assets/serif-latin.woff2" as="font" type="font/woff2" crossorigin')
        ->not->toContain('latin-ext')
        ->toContain('loading="lazy"')
        ->toContain('decoding="async"')
        ->and($cssPos)->toBeInt()
        ->and($fontPos)->toBeInt()
        ->and($fontPos)->toBeGreaterThan($cssPos);
})->group('TG-TST-10', 'TG-APP-24');

test('masaüstü üst menüsü ve sayfa altında Etkinlikler görünür; /etkinlikler yolunda etkin işaretlenir', function (): void {
    $html = siteHtml('/etkinlikler');

    expect($html)
        ->toMatch('/<a href="\/etkinlikler" class="on"\s+aria-current="page"\s+data-test="nav-header-link">Etkinlikler<\/a>/')
        ->toMatch('/<a href="\/etkinlikler"\s+aria-current="page"\s+data-test="footer-link">Etkinlikler<\/a>/');
})->group('TG-APP-20', 'TG-TST-10');

test('var olan veritabanında eksik olan Etkinlikler üst ve alt menü öğeleri migration ile idempotent eklenir', function (): void {
    MenuItem::query()->where('route_name', 'site.etkinlikler')->whereHas('menu', static fn ($q) => $q->whereIn('location', ['header', 'footer']))->delete();

    expect(linkTexts(siteHtml(), 'nav-header-link'))->not->toContain('Etkinlikler')
        ->and(linkTexts(siteHtml(), 'footer-link'))->not->toContain('Etkinlikler');

    $migration = require database_path('migrations/2026_11_27_090000_add_etkinlikler_to_header_and_footer_menus.php');
    $migration->up();
    $migration->up();

    expect(linkTexts(siteHtml(), 'nav-header-link'))
        ->toBe(['Ana Sayfa', 'Aykut Tosun', 'Tefekkürîlik', 'Sohbetler', 'Etkinlikler', 'Kitaplar', 'Yazılar', 'Sözler', 'İletişim'])
        ->and(linkTexts(siteHtml(), 'footer-link'))
        ->toBe(['Etkinlikler', 'İletişim', 'Mobil Uygulama', 'Sitede Ara']);
})->group('TG-APP-20', 'TG-TST-10');

test('Tefekkürîlik üst ve yan menüde Aykut Tosun ardından gelir; /tefekkurilik yolunda etkin işaretlenir ve taslağa alınınca gizlenir', function (): void {
    $page = Page::factory()->system(PageTemplate::Tefekkurilik)->published()->create();

    $html = siteHtml('/tefekkurilik');

    expect($html)
        ->toMatch('/<a href="\/tefekkurilik" class="on"\s+aria-current="page"\s+data-test="nav-header-link">Tefekkürîlik<\/a>/')
        ->toMatch('/<a href="\/tefekkurilik" class="on"\s+aria-current="page"\s+data-test="drawer-link">Tefekkürîlik<\/a>/');

    $page->update(['status' => ContentStatus::Draft]);
    $after = siteHtml('/');

    expect(linkTexts($after, 'nav-header-link'))->not->toContain('Tefekkürîlik')
        ->and(linkTexts($after, 'drawer-link'))->not->toContain('Tefekkürîlik');
})->group('TG-APP-02', 'TG-APP-20', 'TG-TST-10');

test('var olan veritabanında eksik olan Tefekkürîlik sayfası ve menü öğeleri migration ile idempotent eklenir ve geri alınır', function (): void {
    Page::factory()->system(PageTemplate::Biography)->published()->create();
    MenuItem::query()->where('route_name', 'site.tefekkurilik')->delete();

    expect(Page::query()->ofTemplate(PageTemplate::Tefekkurilik)->exists())->toBeFalse()
        ->and(linkTexts(siteHtml(), 'nav-header-link'))->not->toContain('Tefekkürîlik')
        ->and(linkTexts(siteHtml(), 'drawer-link'))->not->toContain('Tefekkürîlik');

    $migration = require database_path('migrations/2026_11_30_090000_add_tefekkurilik_page_and_menu_items.php');
    $migration->up();
    $migration->up();

    $headerLinks = linkTexts(siteHtml(), 'nav-header-link');
    $drawerLinks = linkTexts(siteHtml(), 'drawer-link');

    expect(Page::query()->ofTemplate(PageTemplate::Tefekkurilik)->visible()->count())->toBe(1)
        ->and($headerLinks)->toBe(['Ana Sayfa', 'Aykut Tosun', 'Tefekkürîlik', 'Sohbetler', 'Etkinlikler', 'Kitaplar', 'Yazılar', 'Sözler', 'İletişim'])
        ->and(array_slice($drawerLinks, 0, 3))->toBe(['Ana Sayfa', 'Aykut Tosun', 'Tefekkürîlik']);

    $migration->down();

    expect(Page::query()->ofTemplate(PageTemplate::Tefekkurilik)->exists())->toBeFalse()
        ->and(linkTexts(siteHtml(), 'nav-header-link'))->not->toContain('Tefekkürîlik')
        ->and(linkTexts(siteHtml(), 'drawer-link'))->not->toContain('Tefekkürîlik');
})->group('TG-APP-20', 'TG-DB-03', 'TG-TST-10');

test('masaüstü üst menüde Şiirler yoktur; /siirler ve divân yollarında Yazılar etkin işaretlenir, çekmecede Şiirler grubu görünür', function (string $path): void {
    $html = siteHtml($path);

    expect(linkTexts($html, 'nav-header-link'))->not->toContain('Şiirler')
        ->and($html)->toMatch('/<a href="\/yazilar" class="on"\s+data-test="nav-header-link">Yazılar<\/a>/')
        ->and($html)->toContain('<p class="drawer-group">Şiirler</p>')
        ->and($html)->toContain('href="/siirler"')
        ->and($html)->toContain('href="/siirler/divan"');
})->with(['/siirler', '/siirler/divan', '/siirler/nutuklar', '/siirler/hikmetler'])->group('TG-APP-20', 'TG-TST-10');

test('var olan veritabanında Şiirler üst menüden kalkar ve yan menüde gruba dönüşür; migration idempotent ve geri alınabilirdir', function (): void {
    $migration = require database_path('migrations/2026_11_30_180010_update_siirler_menus_for_divan.php');

    // Eski durumu kur: üst menüde Şiirler var, Yazılar match_paths içinde /siir yok, yan menüde Şiirler tek öğe.
    $migration->down();

    expect(linkTexts(siteHtml(), 'nav-header-link'))
        ->toBe(['Ana Sayfa', 'Aykut Tosun', 'Tefekkürîlik', 'Sohbetler', 'Etkinlikler', 'Kitaplar', 'Yazılar', 'Şiirler', 'Sözler', 'İletişim'])
        ->and(siteHtml())->not->toContain('<p class="drawer-group">Şiirler</p>')
        ->and(linkTexts(siteHtml(), 'drawer-link'))->not->toContain('Nutuklar ve Hikmetler Divânı');

    // İki kez çalıştırma idempotent olmalıdır.
    $migration->up();
    $migration->up();

    $html = siteHtml('/siirler/divan');

    expect(linkTexts($html, 'nav-header-link'))
        ->toBe(['Ana Sayfa', 'Aykut Tosun', 'Tefekkürîlik', 'Sohbetler', 'Etkinlikler', 'Kitaplar', 'Yazılar', 'Sözler', 'İletişim'])
        ->and($html)->toMatch('/<a href="\/yazilar" class="on"\s+data-test="nav-header-link">Yazılar<\/a>/')
        ->and($html)->toContain('<p class="drawer-group">Şiirler</p>')
        ->and(linkTexts($html, 'drawer-link'))->toContain('Şiirler', 'Nutuklar ve Hikmetler Divânı');

    // Geri alma eski durumu tekrar kurar.
    $migration->down();

    expect(linkTexts(siteHtml(), 'nav-header-link'))->toContain('Şiirler')
        ->and(siteHtml())->not->toContain('<p class="drawer-group">Şiirler</p>');
})->group('TG-APP-20', 'TG-DB-03', 'TG-TST-10');

test('mobil üst çubuk paylaşım düğmesi ve kurulu uygulama (standalone) çekmece paylaşım düğmesi çizilir', function (): void {
    $html = siteHtml('/');

    expect($html)
        ->toContain("d.dataset.standalone = '1'")
        ->toContain('data-share')
        ->toContain('data-test="header-share"')
        ->toContain('share-ic-default')
        ->toContain('share-ic-ios')
        ->toContain('class="drawer-app hide-standalone"')
        ->toContain('data-test="drawer-app-link"')
        ->toContain('data-share-site')
        ->toContain('data-test="drawer-share-site"');
})->group('TG-APP-20', 'TG-TST-10');

test('üst çubukta yana açılan arama kutusu ve mobil çekmecede arama formu çizilir', function (): void {
    $html = siteHtml('/');

    expect($html)
        ->toContain('data-test="header-search-open"')
        ->toContain('aria-controls="siteSearch"')
        ->toContain('id="siteSearch"')
        ->toContain('action="/arama"')
        ->toContain('role="search"')
        ->toContain('aria-label="Site içi arama"')
        ->toContain('inert')
        ->toContain('data-test="header-search-input"')
        ->toContain('data-test="header-search-submit"')
        ->toContain('data-test="header-search-close"')
        ->toContain('data-test="drawer-search-form"')
        ->toContain('aria-label="Menüde arama"')
        ->toContain('data-test="drawer-search-input"')
        ->toContain('data-test="drawer-search-submit"')
        ->and(SiteIcon::Search->getLabel())->toBe('Ara (Büyüteç)')
        ->and(SiteIcon::Search->svg())->toContain('<circle');
})->group('TG-APP-20', 'TG-APP-22', 'TG-TST-10');

test('Tefekkürîlik üst ve yan menüde tek bağlantı kalır ve /tefekkurilik/{slug} alt yollarında etkin görünür', function (string $path): void {
    $this->seed(PageSeeder::class);

    $html = siteHtml($path);

    expect($html)->toMatch('/<a href="\/tefekkurilik" class="on"\s+data-test="nav-header-link">Tefekkürîlik<\/a>/')
        ->and(array_count_values(linkTexts($html, 'nav-header-link'))['Tefekkürîlik'] ?? 0)->toBe(1);
})->with(['/tefekkurilik/tefekkuriligin-sembolu', '/tefekkurilik/tefekkur-denizi-irfan-okulu'])->group('TG-APP-20', 'TG-TST-10');

test('Tefekkürîlik alt sekme migration\'ı idempotenttir, geri alınabilir ve özelleştirilmiş kök metni korur', function (): void {
    $migration = require database_path('migrations/2026_12_01_100000_split_tefekkurilik_into_tabs.php');

    // Eski tek sayfalık birleşik durum.
    $root = Page::factory()->system(PageTemplate::Tefekkurilik)->published()->create([
        'title' => TefekkurilikPage::LEGACY_ROOT_TITLE,
        'body' => TefekkurilikPage::legacyBody(),
    ]);

    $migration->up();
    $migration->up();

    expect($root->refresh()->title)->toBe('Tefekkürîlik')
        ->and($root->body)->toBe(TefekkurilikPage::body())
        ->and(Page::query()->ofTemplate(PageTemplate::TefekkurilikAlt)->pluck('slug')->sort()->values()->all())
        ->toBe([TefekkurilikPage::SCHOOL_SLUG, TefekkurilikPage::SYMBOL_SLUG]);

    // Geri alma eski birleşik durumu kurar.
    $migration->down();

    expect($root->refresh()->title)->toBe(TefekkurilikPage::LEGACY_ROOT_TITLE)
        ->and($root->body)->toBe(TefekkurilikPage::legacyBody())
        ->and(Page::query()->ofTemplate(PageTemplate::TefekkurilikAlt)->count())->toBe(0);

    // Editör kök metni özelleştirmişse migration üzerine yazmaz.
    $customBody = [['type' => 'paragraph', 'data' => ['text' => 'Editörün özel Tefekkürîlik metni.']]];
    $root->update(['title' => 'Özel Başlık', 'body' => $customBody]);

    $migration->up();

    expect($root->refresh()->title)->toBe('Özel Başlık')
        ->and($root->body)->toBe($customBody)
        ->and(Page::query()->ofTemplate(PageTemplate::TefekkurilikAlt)->count())->toBe(2);
})->group('TG-APP-20', 'TG-DB-03', 'TG-TST-10');

test('mobil yan menüde Kitaplar grubu altında İrfan Risaleleri ve İlmî ve Tasavvufî Eserler sekme bağlantıları görünür; etkin durum ve taslak gizleme çalışır', function (): void {
    $html = siteHtml('/kitaplar');

    expect($html)
        ->toMatch('/<a href="\/kitaplar" class="on"\s+aria-current="page"\s+data-test="nav-header-link">Kitaplar<\/a>/')
        ->toContain('<p class="drawer-group">Kitaplar</p>')
        ->toMatch('/<a href="\/kitaplar" class="sub on"\s+aria-current="page"\s+data-test="drawer-link">İrfan Risaleleri<\/a>/')
        ->toMatch('/<a href="\/kitaplar\/ilmi-ve-tasavvufi-eserler" class="sub"\s+data-test="drawer-link">İlmî ve Tasavvufî Eserler<\/a>/')
        ->not->toContain('Kitaplar · İrfan Risaleleri');

    BookSeries::query()->create(['title' => 'İrfan Risaleleri', 'slug' => 'irfan-risaleleri', 'status' => ContentStatus::Published, 'sort_order' => 1]);
    $ilmi = BookSeries::query()->create(['title' => 'İlmî ve Tasavvufî Eserler', 'slug' => 'ilmi-ve-tasavvufi-eserler', 'status' => ContentStatus::Published, 'sort_order' => 2]);

    $secondTabHtml = siteHtml('/kitaplar/ilmi-ve-tasavvufi-eserler');

    expect($secondTabHtml)
        ->toMatch('/<a href="\/kitaplar" class="on"\s+data-test="nav-header-link">Kitaplar<\/a>/')
        ->toMatch('/<a href="\/kitaplar" class="sub"\s+data-test="drawer-link">İrfan Risaleleri<\/a>/')
        ->toMatch('/<a href="\/kitaplar\/ilmi-ve-tasavvufi-eserler" class="sub on"\s+aria-current="page"\s+data-test="drawer-link">İlmî ve Tasavvufî Eserler<\/a>/');

    $ilmi->update(['status' => ContentStatus::Draft]);
    $partial = siteHtml('/');

    expect($partial)->toContain('<p class="drawer-group">Kitaplar</p>')
        ->and(linkTexts($partial, 'drawer-link'))->toContain('İrfan Risaleleri')
        ->not->toContain('İlmî ve Tasavvufî Eserler');

    $ilmi->update(['status' => ContentStatus::Published]);

    expect(linkTexts(siteHtml('/'), 'drawer-link'))->toContain('İrfan Risaleleri', 'İlmî ve Tasavvufî Eserler');
})->group('TG-APP-02', 'TG-APP-20', 'TG-TST-10');

test('var olan veritabanında mobil yan menüdeki Kitaplar çapa bağlantıları sekme yollarına güncellenir; migration idempotent ve geri alınabilirdir', function (): void {
    $legacyMigration = require database_path('migrations/2026_12_02_100000_update_kitaplar_drawer_menu.php');
    $tabsMigration = require database_path('migrations/2026_12_03_090000_update_kitaplar_drawer_menu_for_tabs.php');

    // Eski çapa durumuna geri al.
    $tabsMigration->down();

    $anchorHtml = siteHtml();

    expect($anchorHtml)
        ->toContain('<p class="drawer-group">Kitaplar</p>')
        ->toContain('href="/kitaplar#irfan-risaleleri"')
        ->toContain('href="/kitaplar#ilmi-ve-tasavvufi-eserler"');

    // En eski tekil öğe durumundan iki migration'ı art arda çalıştırmak idempotent olmalıdır.
    $legacyMigration->down();
    expect(siteHtml())->not->toContain('<p class="drawer-group">Kitaplar</p>')
        ->and(linkTexts(siteHtml(), 'drawer-link'))->toContain('Kitaplar · İrfan Risaleleri');

    $legacyMigration->up();
    $tabsMigration->up();
    $tabsMigration->up();

    $updatedHtml = siteHtml();
    $drawer = Menu::query()->where('location', MenuLocation::Drawer->value)->firstOrFail();
    $group = MenuItem::query()->where('menu_id', $drawer->id)->where('link_type', MenuLinkType::Group->value)->where('label', 'Kitaplar')->sole();

    expect($updatedHtml)
        ->toContain('<p class="drawer-group">Kitaplar</p>')
        ->toContain('href="/kitaplar"')
        ->toContain('href="/kitaplar/ilmi-ve-tasavvufi-eserler"')
        ->not->toContain('href="/kitaplar#irfan-risaleleri"')
        ->not->toContain('href="/kitaplar#ilmi-ve-tasavvufi-eserler"')
        ->and(linkTexts($updatedHtml, 'drawer-link'))
        ->toContain('İrfan Risaleleri', 'İlmî ve Tasavvufî Eserler')
        ->and(MenuItem::query()->where('parent_id', $group->id)->count())->toBe(2)
        ->and(linkTexts($updatedHtml, 'nav-header-link'))
        ->toBe(['Ana Sayfa', 'Aykut Tosun', 'Tefekkürîlik', 'Sohbetler', 'Etkinlikler', 'Kitaplar', 'Yazılar', 'Sözler', 'İletişim']);

    // Geri alma çapa bağlantılarını tekrar kurar.
    $tabsMigration->down();

    $rolledBackHtml = siteHtml();

    expect($rolledBackHtml)
        ->toContain('href="/kitaplar#irfan-risaleleri"')
        ->toContain('href="/kitaplar#ilmi-ve-tasavvufi-eserler"');
})->group('TG-APP-20', 'TG-DB-03', 'TG-TST-10');

test('Türkçe ek harfler için ayrılmış küçük yazı tipi alt kümeleri vardır ve ana sayfa uygulama kartı simgesi tembel yüklenir', function (): void {
    $fontsCss = (string) file_get_contents(resource_path('css/fonts.css'));

    foreach ([
        'cinzel-normal-tr.woff2',
        'cormorant-garamond-italic-tr.woff2',
        'cormorant-garamond-normal-tr.woff2',
        'source-sans-3-normal-tr.woff2',
    ] as $file) {
        expect(is_file(resource_path('fonts/'.$file)))->toBeTrue($file)
            ->and($fontsCss)->toContain("url('../fonts/{$file}')");
    }

    // Türkçe harfler (Ğğ, İ, Şş) ayrı tr alt kümesinde olduğundan genel latin-ext aralığı onları çekmez.
    expect($fontsCss)
        ->toContain('U+011E-011F, U+0130, U+015E-015F')
        ->toContain('U+0100-011D, U+0120-012F, U+0132-015D, U+0160-02BA');

    $html = siteHtml();

    expect($html)->toMatch('/<div class="card app-card">\s*<img[^>]*loading="lazy"[^>]*decoding="async"/s');
})->group('TG-APP-24', 'TG-TST-10');
