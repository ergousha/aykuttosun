<?php

declare(strict_types=1);

namespace Database\Seeders\Modules;

use App\Domain\Settings\Settings;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Domain\Site\MenuLinkType;
use App\Domain\Site\MenuLocation;
use App\Domain\Site\SiteIcon;
use App\Models\ContactChannel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Support\Site\SiteShell;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Route;

/**
 * Site kabuğu (Dalga B3): eski sitenin menüleri (tools/template.html), iletişim kanalları (data.js "iletisim") ve
 * kabuk ayarlarının varsayılanları. Tekrar çalıştırılabilir: var olan menüye, dolu kanal tablosuna ve kayıtlı
 * ayarlara dokunmaz. Tek istisna (Dalga C entegrasyonu, docs/kararlar.md K-CE-04): adresi tam olarak bir modül
 * sayfasının eski adresi olan `url` öğeleri aynı sayfanın adlandırılmış rotasına (`route`) çevrilir; bağlantı
 * aynı kalır, öğe eklenmez, başka alanı değişmez. Menüler ve kanallar gerçek (yayındaki) site verisidir, sahte veri değildir; yine de testlerde
 * gerçek telefon numarası bulunmasın diye (TG-TST-06) kanallar test ortamında eklenmez.
 */
class SiteShellSeeder extends Seeder
{
    private const array SHELL_SETTINGS = [
        SiteShell::DEFAULT_THEME,
        SiteShell::LOGO_HEADER,
        SiteShell::OG_IMAGE,
        SiteShell::APP_ICON,
        SiteShell::APP_DESCRIPTION,
    ];

    /**
     * Eski adres → modülün rota adı. Rota yoksa (modül kaldırıldıysa) öğe `url` olarak kalır. Seri adresleri
     * (/sohbet/mesnevi …) parametreli rota olduğundan menüde `url` kalır (K-C6-06, K-CE-04).
     */
    public const array ROUTE_ITEMS = [
        '/aykut-tosun' => 'site.biyografi',
        '/tefekkurilik' => 'site.tefekkurilik',
        '/sohbetler' => 'site.sohbetler',
        '/podcastler' => 'site.podcastler',
        '/etkinlikler' => 'site.etkinlikler',
        '/etkinlikler/tevhidhane' => 'site.etkinlikler.tevhidhane',
        '/kitaplar' => 'site.kitaplar',
        '/yazilar' => 'site.yazilar',
        '/makaleler' => 'site.makaleler',
        '/denemeler' => 'site.denemeler',
        '/basinda' => 'site.basinda',
        '/siirler' => 'site.siirler',
        '/siirler/divan' => 'site.siirler.divan',
        '/sozler' => 'site.sozler',
        '/iletisim' => 'site.iletisim',
        '/uygulama' => 'site.uygulama',
    ];

    public function run(Settings $settings): void
    {
        foreach (self::SHELL_SETTINGS as $key) {
            $settings->setDefault($key, SiteShell::DEFAULTS[$key]);
        }

        foreach (self::menus() as $location => [$name, $items]) {
            $this->seedMenu(MenuLocation::from($location), $name, $items);
        }

        self::convertModuleUrls();

        if (! app()->environment('testing') && ! ContactChannel::query()->exists()) {
            $this->seedContactChannels();
        }
    }

    /**
     * @return array<string, array{0: string, 1: list<array<string, mixed>>}>
     */
    public static function menus(): array
    {
        $writings = ['/makale', '/makaleler', '/deneme', '/denemeler', '/basinda', '/siir', '/siirler'];

        return [
            MenuLocation::Header->value => ['Masaüstü üst menü', [
                ['label' => 'Ana Sayfa', 'link_type' => MenuLinkType::Route, 'route_name' => 'home'],
                ['label' => 'Aykut Tosun', 'url' => '/aykut-tosun'],
                ['label' => 'Tefekkürîlik', 'url' => '/tefekkurilik'],
                ['label' => 'Sohbetler', 'url' => '/sohbetler', 'match_paths' => ['/sohbet']],
                ['label' => 'Etkinlikler', 'url' => '/etkinlikler', 'match_paths' => ['/etkinlik']],
                ['label' => 'Kitaplar', 'url' => '/kitaplar', 'match_paths' => ['/risale']],
                ['label' => 'Yazılar', 'url' => '/yazilar', 'match_paths' => $writings],
                ['label' => 'Sözler', 'url' => '/sozler'],
                ['label' => 'İletişim', 'url' => '/iletisim'],
            ]],
            MenuLocation::Drawer->value => ['Mobil yan menü', [
                ['label' => 'Ana Sayfa', 'link_type' => MenuLinkType::Route, 'route_name' => 'home'],
                ['label' => 'Aykut Tosun', 'url' => '/aykut-tosun'],
                ['label' => 'Tefekkürîlik', 'url' => '/tefekkurilik'],
                ['label' => 'Sohbetler', 'link_type' => MenuLinkType::Group, 'children' => [
                    ['label' => 'Mesnevî-i Şerîf Sohbetleri', 'url' => '/sohbet/mesnevi'],
                    ['label' => 'İrfan Sohbetleri', 'url' => '/sohbet/irfan'],
                    ['label' => 'Nutukların İrfân Dili', 'url' => '/sohbet/nutuklar'],
                    ['label' => 'Kelâm-ı Kadîm', 'url' => '/sohbet/kelam-i-kadim'],
                ]],
                ['label' => 'Podcastler', 'url' => '/podcastler'],
                ['label' => 'Etkinlikler', 'link_type' => MenuLinkType::Group, 'children' => [
                    ['label' => 'Açık Etkinlikler', 'url' => '/etkinlikler', 'match_paths' => ['/etkinlik']],
                    ['label' => 'Tevhidhâne', 'url' => '/etkinlikler/tevhidhane', 'match_paths' => ['/etkinlikler/tevhidhane']],
                ]],
                ['label' => 'Kitaplar', 'link_type' => MenuLinkType::Group, 'children' => [
                    ['label' => 'İrfan Risaleleri', 'url' => '/kitaplar'],
                    ['label' => 'İlmî ve Tasavvufî Eserler', 'url' => '/kitaplar/ilmi-ve-tasavvufi-eserler'],
                ]],
                ['label' => 'Yazılar', 'link_type' => MenuLinkType::Group, 'children' => [
                    ['label' => 'Makaleler', 'url' => '/makaleler'],
                    ['label' => 'Denemeler', 'url' => '/denemeler'],
                    ['label' => 'Basında Yayımlananlar', 'url' => '/basinda', 'match_paths' => ['/basinda']],
                ]],
                ['label' => 'Şiirler', 'link_type' => MenuLinkType::Group, 'children' => [
                    ['label' => 'Şiirler', 'url' => '/siirler'],
                    ['label' => 'Nutuklar ve Hikmetler Divânı', 'url' => '/siirler/divan', 'match_paths' => ['/siirler/nutuklar', '/siirler/hikmetler']],
                ]],
                ['label' => 'Sözler', 'url' => '/sozler'],
                ['label' => 'İletişim', 'url' => '/iletisim'],
            ]],
            MenuLocation::Tabbar->value => ['Mobil alt çubuk', [
                ['label' => 'Ana Sayfa', 'link_type' => MenuLinkType::Route, 'route_name' => 'home', 'icon' => SiteIcon::Home],
                ['label' => 'Sohbetler', 'url' => '/sohbetler', 'icon' => SiteIcon::Play, 'match_paths' => ['/sohbet', '/podcastler']],
                ['label' => 'Yazılar', 'url' => '/yazilar', 'icon' => SiteIcon::Document, 'match_paths' => $writings],
                ['label' => 'Sözler', 'url' => '/sozler', 'icon' => SiteIcon::Quote],
            ]],
            MenuLocation::Footer->value => ['Sayfa altı', [
                ['label' => 'Etkinlikler', 'url' => '/etkinlikler', 'match_paths' => ['/etkinlik']],
                ['label' => 'İletişim', 'url' => '/iletisim'],
                ['label' => 'Mobil Uygulama', 'url' => '/uygulama'],
                // Eski sitede genel arama yoktu; yeni veritabanlarında sayfa altına eklenir (K-CE-05).
                ['label' => 'Sitede Ara', 'link_type' => MenuLinkType::Route, 'route_name' => 'site.arama'],
            ]],
        ];
    }

    /**
     * Var olan veritabanlarında B3'ün `url` olarak kurduğu modül öğelerini rotaya çevirir. Yalnızca adresi
     * ROUTE_ITEMS'taki bir yolla birebir aynı (sondaki eğik çizgi hariç) olan `url` öğelerine dokunur; etiket,
     * sıra, etkinlik, simge ve match_paths korunur. İkinci çalıştırmada çevrilecek öğe kalmaz.
     *
     * @return int çevrilen öğe sayısı
     */
    public static function convertModuleUrls(): int
    {
        $converted = 0;

        foreach (MenuItem::query()->where('link_type', MenuLinkType::Url->value)->whereNotNull('url')->get() as $item) {
            $path = rtrim(trim((string) $item->url), '/');
            $route = self::ROUTE_ITEMS[$path] ?? null;

            if ($route === null || ! Route::has($route)) {
                continue;
            }

            $item->forceFill(['link_type' => MenuLinkType::Route, 'route_name' => $route, 'url' => null])->save();
            $converted++;
        }

        return $converted;
    }

    /**
     * @param  list<array<string, mixed>>  $items
     */
    private function seedMenu(MenuLocation $location, string $name, array $items): void
    {
        if (Menu::query()->where('location', $location->value)->exists()) {
            return;
        }

        $menu = Menu::query()->create(['location' => $location, 'name' => $name]);

        foreach ($items as $position => $item) {
            $parent = $this->createItem($menu, $item, $position + 1);

            /** @var list<array<string, mixed>> $children */
            $children = $item['children'] ?? [];

            foreach ($children as $childPosition => $child) {
                $this->createItem($menu, $child, $childPosition + 1, $parent);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $item
     */
    private function createItem(Menu $menu, array $item, int $position, ?MenuItem $parent = null): MenuItem
    {
        unset($item['children']);

        return MenuItem::query()->create([
            'link_type' => MenuLinkType::Url,
            ...$item,
            'menu_id' => $menu->id,
            'parent_id' => $parent?->id,
            'sort_order' => $position,
        ]);
    }

    private function seedContactChannels(): void
    {
        $channels = [
            ContactGroup::School->value => [
                [ContactChannelType::Phone, 'Telefon', '0552 913 12 11', 'tel:+905529131211', false],
                [ContactChannelType::WhatsApp, 'WhatsApp', 'Mesaj gönderin', 'https://api.whatsapp.com/send?phone=905529131211', false],
                [ContactChannelType::Email, 'E-posta', 'tefekkurdeniziirfanokulu@gmail.com', 'mailto:tefekkurdeniziirfanokulu@gmail.com', false],
                [ContactChannelType::Instagram, 'Instagram', '@tefekkurdeniziirfanokulu', 'https://www.instagram.com/tefekkurdeniziirfanokulu/', true],
                [ContactChannelType::Facebook, 'Facebook', 'tefekkurdeniziirfanokulu', 'https://www.facebook.com/tefekkurdeniziirfanokulu', false],
                [ContactChannelType::TikTok, 'TikTok', '@tefekkurdeniziirfanokulu', 'https://www.tiktok.com/@tefekkurdeniziirfanokulu', false],
            ],
            ContactGroup::Author->value => [
                [ContactChannelType::YouTube, 'YouTube', '@aykuttosunofficial', 'https://www.youtube.com/@aykuttosunofficial', true],
                [ContactChannelType::Instagram, 'Instagram', '@aykuttosunofficial', 'https://www.instagram.com/aykuttosunofficial/', false],
                [ContactChannelType::Facebook, 'Facebook', 'aykuttosunofficial', 'https://www.facebook.com/aykuttosunofficial/', false],
                [ContactChannelType::Email, 'E-posta', 'aykuttosun85@gmail.com', 'mailto:aykuttosun85@gmail.com', false],
            ],
        ];

        // Sayfa altı sırası eski siteyle aynı: YouTube, Instagram (sort_order 1, 4).
        foreach ($channels as $group => $rows) {
            foreach ($rows as $position => [$type, $label, $handle, $url, $footer]) {
                ContactChannel::query()->create([
                    'group' => $group,
                    'type' => $type,
                    'label' => $label,
                    'handle' => $handle,
                    'url' => $url,
                    'show_in_footer' => $footer,
                    'sort_order' => $position + 1,
                ]);
            }
        }
    }
}
