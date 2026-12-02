<?php

declare(strict_types=1);

use App\Domain\Site\MenuLinkType;
use App\Domain\Site\MenuLocation;
use App\Domain\Site\SiteIcon;
use App\Models\ContactChannel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Support\Site\SiteShell;
use Database\Seeders\Modules\SiteShellSeeder;
use Illuminate\Http\Request;

test('kabuk tohumu eski sitenin dört menüsünü kurar ve tekrar çalıştırılabilir', function (): void {
    $this->seed(SiteShellSeeder::class);
    $items = MenuItem::query()->count();

    settings()->set(SiteShell::DEFAULT_THEME, 'dark');
    Menu::query()->where('location', MenuLocation::Footer->value)->firstOrFail()->update(['name' => 'Elle değişti']);

    $this->seed(SiteShellSeeder::class);

    expect(Menu::query()->pluck('location')->map->value->sort()->values()->all())->toBe(['drawer', 'footer', 'header', 'tabbar'])
        ->and(MenuItem::query()->count())->toBe($items)
        ->and(Menu::query()->where('location', 'footer')->value('name'))->toBe('Elle değişti')
        ->and(settings(SiteShell::DEFAULT_THEME))->toBe('dark')
        ->and(settings(SiteShell::LOGO_HEADER))->toBe('/brand/svg/aykut-tosun-yatay-altin-krem.svg');
})->group('TG-APP-20');

test('testlerde gerçek iletişim bilgileri tohumlanmaz', function (): void {
    $this->seed(SiteShellSeeder::class);

    expect(ContactChannel::query()->count())->toBe(0);
})->group('TG-TST-06');

test('tohumdaki marka varsayılanları depoda vardır', function (): void {
    foreach ([SiteShell::LOGO_HEADER, SiteShell::OG_IMAGE, SiteShell::APP_ICON] as $key) {
        expect(public_path(ltrim(SiteShell::DEFAULTS[$key], '/')))->toBeFile();
    }
});

test('tohum modül sayfalarının eski url öğelerini aynı adrese giden rotaya çevirir; diğer öğelere dokunmaz ve tekrar çalıştırılabilir', function (): void {
    // Dalga C öncesi veritabanı: B3'ün menüleri url öğeleriyle kurulmuş, editör de kendi öğelerini eklemiş.
    $header = Menu::query()->create(['location' => MenuLocation::Header, 'name' => 'Üst menü']);
    $make = static fn (array $attributes): MenuItem => MenuItem::query()->create(['menu_id' => $header->id, 'link_type' => MenuLinkType::Url, ...$attributes]);
    $sozler = $make(['label' => 'Hikmetli Sözler', 'url' => '/sozler/', 'match_paths' => ['/soz'], 'is_active' => false, 'icon' => SiteIcon::Quote]);
    $series = $make(['label' => 'Mesnevî', 'url' => '/sohbet/mesnevi']);
    $events = $make(['label' => 'Etkinlikler', 'url' => '/etkinlikler']);
    $custom = $make(['label' => 'Sözler araması', 'url' => '/sozler?q=sabir']);
    $external = $make(['label' => 'Okul', 'url' => 'https://www.tefekkurdenizi.com/sozler']);
    $route = $make(['label' => 'Ana Sayfa', 'link_type' => MenuLinkType::Route, 'route_name' => 'home']);
    foreach (array_keys(SiteShellSeeder::ROUTE_ITEMS) as $path) {
        $make(['label' => 'Öğe '.$path, 'url' => $path]);
    }
    $before = $header->items()->count();

    // +2: "/sozler/" (sondaki eğik çizgi) ve "/etkinlikler" (D1'den beri rota, K-D1-01).
    expect(SiteShellSeeder::convertModuleUrls())->toBe(count(SiteShellSeeder::ROUTE_ITEMS) + 2)
        ->and(SiteShellSeeder::convertModuleUrls())->toBe(0);

    $this->seed(SiteShellSeeder::class);

    expect($header->items()->count())->toBe($before)
        ->and($sozler->refresh()->only(['label', 'link_type', 'route_name', 'url', 'match_paths', 'is_active', 'icon']))->toBe([
            'label' => 'Hikmetli Sözler', 'link_type' => MenuLinkType::Route, 'route_name' => 'site.sozler', 'url' => null,
            'match_paths' => ['/soz'], 'is_active' => false, 'icon' => SiteIcon::Quote,
        ])
        ->and($series->refresh()->link_type)->toBe(MenuLinkType::Url)
        ->and($events->refresh()->route_name)->toBe('site.etkinlikler')
        ->and($custom->refresh()->url)->toBe('/sozler?q=sabir')
        ->and($external->refresh()->url)->toBe('https://www.tefekkurdenizi.com/sozler')
        ->and($route->refresh()->route_name)->toBe('home');

    foreach (SiteShellSeeder::ROUTE_ITEMS as $path => $name) {
        expect(MenuItem::query()->where('label', 'Öğe '.$path)->value('route_name'))->toBe($name)
            ->and(route($name, [], false))->toBe($path);
    }
})->group('TG-APP-20');

test('yeni veritabanında modül öğeleri rota olarak kurulur ve site menülerinde eski adresleri verir', function (): void {
    $this->seed(SiteShellSeeder::class);

    expect(MenuItem::query()->where('link_type', MenuLinkType::Url->value)->orderBy('id')->pluck('url')->all())
        ->toBe([
            '/sohbet/mesnevi',
            '/sohbet/irfan',
            '/sohbet/nutuklar',
            '/sohbet/kelam-i-kadim',
            '/kitaplar#irfan-risaleleri',
            '/kitaplar#ilmi-ve-tasavvufi-eserler',
        ])
        ->and(MenuItem::query()->where('link_type', MenuLinkType::Route->value)->count())->toBe(28);

    $html = (string) $this->get('/sozler')->assertOk()->getContent();

    foreach (array_keys(SiteShellSeeder::ROUTE_ITEMS) as $path) {
        expect($html)->toContain('href="'.$path.'"');
    }
})->group('TG-APP-20');

test('üretim TrustHosts etkinken menü rota eşleştirmesi localhost yerine güvenilen alan adını kullanır', function (): void {
    $this->seed(SiteShellSeeder::class);

    Request::setTrustedHosts(['^(.+\.)?aykuttosun\.org$']);

    try {
        $this->get('https://aykuttosun.org/sozler')
            ->assertOk()
            ->assertSee('data-test="site-menu"', false);
    } finally {
        Request::setTrustedHosts([]);
    }
})->group('TG-APP-20', 'TG-SEC-10');
