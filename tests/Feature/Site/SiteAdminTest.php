<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Site\ContactChannelType;
use App\Domain\Site\ContactGroup;
use App\Domain\Site\MenuLinkType;
use App\Domain\Site\MenuLocation;
use App\Filament\Pages\SiteSettings;
use App\Filament\Resources\AuditLogs\AuditLogPresenter;
use App\Filament\Resources\ContactChannels\ContactChannelResource;
use App\Filament\Resources\ContactChannels\Pages\CreateContactChannel;
use App\Filament\Resources\ContactChannels\Pages\ListContactChannels;
use App\Filament\Resources\Menus\MenuResource;
use App\Filament\Resources\Menus\Pages\EditMenu;
use App\Models\AuditLog;
use App\Models\ContactChannel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\User;
use App\Support\PageCache\PageCache;
use App\Support\Site\SiteShell;
use Database\Seeders\Modules\SiteShellSeeder;
use Filament\Facades\Filament;
use Livewire\Livewire;

beforeEach(function (): void {
    $this->seed(SiteShellSeeder::class);
    Filament::setCurrentPanel('panel');
});

test('menüler, iletişim kanalları ve ayarlar yalnızca Admin içindir', function (string $url): void {
    $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();
    $this->actingAs(User::factory()->editor()->create())->get($url)->assertForbidden();
})->with([
    'menüler' => fn (): string => MenuResource::getUrl('index'),
    'menü düzenleme' => fn (): string => MenuResource::getUrl('edit', ['record' => Menu::query()->firstOrFail()]),
    'iletişim kanalları' => fn (): string => ContactChannelResource::getUrl('index'),
    'yeni kanal' => fn (): string => ContactChannelResource::getUrl('create'),
    'ayarlar' => fn (): string => SiteSettings::getUrl(),
])->group('TG-APP-20', 'TG-SEC-01');

test('policy: Editör ve pasif Admin site kayıtlarını yönetemez', function (): void {
    $admin = User::factory()->admin()->create();
    $editor = User::factory()->editor()->create();
    $inactive = User::factory()->admin()->inactive()->create();
    $menu = Menu::query()->firstOrFail();
    $channel = ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::Phone, 'label' => 'Telefon', 'handle' => '+90 555 000 00 01']);

    foreach (['viewAny', 'create', 'reorder', 'deleteAny'] as $ability) {
        expect($admin->can($ability, Menu::class))->toBeTrue()
            ->and($editor->can($ability, Menu::class))->toBeFalse()
            ->and($inactive->can($ability, ContactChannel::class))->toBeFalse()
            ->and($editor->can($ability, ContactChannel::class))->toBeFalse();
    }

    expect($admin->can('update', $menu))->toBeTrue()
        ->and($editor->can('update', $menu))->toBeFalse()
        ->and($editor->can('delete', $channel))->toBeFalse()
        ->and($editor->can('update', MenuItem::query()->firstOrFail()))->toBeFalse()
        ->and($admin->can('update', $channel))->toBeTrue();
})->group('TG-APP-20');

test('Editör panel menüsünde Site ayar ekranlarını görmez', function (): void {
    $this->actingAs(User::factory()->editor()->create())->get('/panel')
        ->assertOk()
        ->assertDontSee(ContactChannelResource::getUrl('index'))
        ->assertDontSee(MenuResource::getUrl('index'))
        ->assertDontSee(SiteSettings::getUrl());
})->group('TG-APP-20');

test('Admin panel menüsünde Site grubu altında Menüler, İletişim Kanalları ve Ayarlar vardır', function (): void {
    $this->actingAs(User::factory()->admin()->create())->get('/panel')
        ->assertOk()
        ->assertSee(ContactChannelResource::getUrl('index'))
        ->assertSee(MenuResource::getUrl('index'))
        ->assertSee(SiteSettings::getUrl());
})->group('TG-APP-20');

test('Admin iletişim kanalı ekler; adres yoksa telefondan türetilir, güvensiz adres reddedilir', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(CreateContactChannel::class)
        ->fillForm([
            'group' => ContactGroup::School->value,
            'type' => ContactChannelType::Instagram->value,
            'label' => 'Instagram',
            'url' => 'javascript:alert(1)',
        ])
        ->call('create')
        ->assertHasFormErrors(['url']);

    Livewire::test(CreateContactChannel::class)
        ->fillForm([
            'group' => ContactGroup::School->value,
            'type' => ContactChannelType::Phone->value,
            'label' => 'Telefon',
            'handle' => '0555 000 00 01',
            'show_in_footer' => true,
        ])
        ->call('create')
        ->assertHasNoFormErrors();

    $channel = ContactChannel::query()->where('label', 'Telefon')->firstOrFail();

    expect($channel->href())->toBe('tel:+905550000001')
        ->and($channel->isExternal())->toBeFalse()
        ->and($channel->sort_order)->toBe(1)
        ->and(AuditLog::query()->where('auditable_type', $channel->getMorphClass())->count())->toBe(1);
})->group('TG-APP-20', 'TG-SEC-08');

test('iletişim kanalları sürükle-bırak ile sıralanır', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $a = ContactChannel::query()->create(['group' => ContactGroup::Author, 'type' => ContactChannelType::YouTube, 'label' => 'A', 'url' => 'https://a.example']);
    $b = ContactChannel::query()->create(['group' => ContactGroup::Author, 'type' => ContactChannelType::X, 'label' => 'B', 'url' => 'https://b.example']);

    expect([$a->sort_order, $b->sort_order])->toBe([1, 2]);

    $logs = AuditLog::query()->count();
    $version = app(PageCache::class)->version();

    Livewire::test(ListContactChannels::class)
        ->call('reorderTable', [(string) $b->id, (string) $a->id]);

    // Sıralama sorgu-oluşturucuyla yazılır, model olayları çalışmaz: denetim kaydı ve önbellek ayrıca (K-BD-04).
    $log = AuditLog::query()->latest('id')->firstOrFail();

    expect([$a->fresh()?->sort_order, $b->fresh()?->sort_order])->toBe([2, 1])
        ->and(AuditLog::query()->count())->toBe($logs + 1)
        ->and($log->action)->toBe(AuditAction::Update)
        ->and($log->auditable_type)->toBe($a->getMorphClass())
        ->and($log->summary)->toBe(['reorder' => [$b->id, $a->id]])
        ->and(AuditLogPresenter::summary($log))->toBe("Yeni sıra: #{$b->id}, #{$a->id}")
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version);
})->group('TG-APP-20', 'TG-SEC-06', 'TG-APP-24', 'TG-TST-10');

test('sıralanabilir her panel tablosu denetim kaydı ve önbellek yenilemesi bağlar', function (): void {
    $files = array_filter(
        iterator_to_array(new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path('Filament'), FilesystemIterator::SKIP_DOTS))),
        fn (SplFileInfo $file): bool => $file->getExtension() === 'php' && str_contains((string) file_get_contents($file->getPathname()), '->reorderable(\''),
    );

    expect($files)->not->toBeEmpty();

    foreach ($files as $file) {
        expect((string) file_get_contents($file->getPathname()))->toContain('->afterReordering(AuditedReordering::for(');
    }
})->group('TG-SEC-06', 'TG-TST-10');

test('Admin menüyü iç içe öğelerle düzenler; site anında güncellenir', function (): void {
    $admin = User::factory()->admin()->create();
    $menu = Menu::query()->where('location', MenuLocation::Drawer->value)->firstOrFail();

    // Önbellekli sayfa
    $this->get('/')->assertHeader('X-Page-Cache', 'MISS');
    $this->get('/')->assertHeader('X-Page-Cache', 'HIT');

    $this->actingAs($admin);
    $component = Livewire::test(EditMenu::class, ['record' => $menu->getRouteKey()]);
    $state = $component->get('data.rootItems');
    $first = array_key_first($state);
    $state[$first]['label'] = 'Başlangıç';
    $state['yeni-grup'] = [
        'label' => 'Yeni Grup',
        'link_type' => MenuLinkType::Group->value,
        'url' => null,
        'route_name' => null,
        'icon' => null,
        'match_paths' => [],
        'opens_in_new_tab' => false,
        'is_active' => true,
        'children' => [
            'alt-1' => ['label' => 'Alt Bağlantı', 'link_type' => MenuLinkType::Url->value, 'url' => '/alt-baglanti', 'route_name' => null, 'icon' => null, 'match_paths' => [], 'opens_in_new_tab' => false, 'is_active' => true],
        ],
    ];

    $component->set('data.rootItems', $state)
        ->call('save')
        ->assertHasNoFormErrors();

    $group = MenuItem::query()->where('label', 'Yeni Grup')->firstOrFail();
    $child = MenuItem::query()->where('label', 'Alt Bağlantı')->firstOrFail();

    expect($group->menu_id)->toBe($menu->id)
        ->and($child->parent_id)->toBe($group->id)
        ->and($child->menu_id)->toBe($menu->id);

    auth()->logout();
    $this->flushSession();

    $html = (string) $this->get('/')->assertHeader('X-Page-Cache', 'MISS')->getContent();

    expect($html)->toContain('<p class="drawer-group">Yeni Grup</p>')
        ->toContain('Alt Bağlantı')
        ->toContain('>Başlangıç</a>');
})->group('TG-APP-20', 'TG-APP-24');

test('alt çubuk en fazla 4 öğe ve simge ister', function (): void {
    $this->actingAs(User::factory()->admin()->create());
    $menu = Menu::query()->where('location', MenuLocation::Tabbar->value)->firstOrFail();

    $component = Livewire::test(EditMenu::class, ['record' => $menu->getRouteKey()]);
    $state = $component->get('data.rootItems');
    $state['bes'] = ['label' => 'Beşinci', 'link_type' => 'url', 'url' => '/besinci', 'route_name' => null, 'icon' => null, 'match_paths' => [], 'opens_in_new_tab' => false, 'is_active' => true, 'children' => []];

    $component->set('data.rootItems', $state)->call('save')->assertHasFormErrors(['rootItems']);
})->group('TG-APP-20');

test('ayarlar kaydedilir, önbellekli ayarlar ve tam sayfa önbelleği yenilenir', function (): void {
    $this->get('/')->assertHeader('X-Page-Cache', 'MISS');
    $this->get('/')->assertHeader('X-Page-Cache', 'HIT');
    $version = app(PageCache::class)->version();

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(SiteSettings::class)
        ->assertSet('data.site_name', 'Aykut Tosun')
        ->assertDontSee('Tefekkür Denizi logosu')
        ->set('data.motto', 'Panelden gelen özdeyiş')
        ->set('data.default_theme', 'dark')
        ->set('data.logo_header', '/brand/svg/aykut-tosun-yatay-beyaz.svg')
        ->call('save')
        ->assertHasNoFormErrors()
        ->assertNotified('Ayarlar kaydedildi');

    expect(settings(SiteShell::MOTTO))->toBe('Panelden gelen özdeyiş')
        ->and(settings(SiteShell::DEFAULT_THEME))->toBe('dark')
        ->and(app(PageCache::class)->version())->toBeGreaterThan($version)
        ->and(AuditLog::query()->latest('id')->value('summary')['settings'] ?? [])->toContain(SiteShell::DEFAULT_THEME, SiteShell::MOTTO, SiteShell::LOGO_HEADER);

    auth()->logout();
    $this->flushSession();

    $this->get('/')->assertHeader('X-Page-Cache', 'MISS')
        ->assertSee('Panelden gelen özdeyiş')
        ->assertSee('<meta name="td-theme-default" content="dark">', false);
})->group('TG-APP-20', 'TG-APP-24');

test('ayarlar: logo yalnızca depodaki marka dosyalarından seçilir, zorunlu alanlar boş geçilemez', function (): void {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(SiteSettings::class)
        ->set('data.logo_header', 'https://kotu.example/logo.svg')
        ->set('data.site_name', '')
        ->call('save')
        ->assertHasFormErrors(['logo_header', 'site_name']);
})->group('TG-APP-20');

test('Editör ayarları kaydedemez', function (): void {
    $this->actingAs(User::factory()->editor()->create());

    Livewire::test(SiteSettings::class)->assertForbidden();
})->group('TG-APP-20');

test('menü, menü öğesi ve iletişim kanalı kaydı tam sayfa önbelleğini geçersiz kılar', function (string $change): void {
    $before = app(PageCache::class)->version();

    match ($change) {
        'menu' => Menu::query()->firstOrFail()->update(['name' => 'Değişti']),
        'item' => MenuItem::query()->firstOrFail()->update(['label' => 'Değişti']),
        'item-delete' => MenuItem::query()->firstOrFail()->delete(),
        'channel' => ContactChannel::query()->create(['group' => ContactGroup::School, 'type' => ContactChannelType::Email, 'label' => 'E-posta', 'handle' => 'a@example.com']),
    };

    expect(app(PageCache::class)->version())->toBeGreaterThan($before);
})->with(['menu', 'item', 'item-delete', 'channel'])->group('TG-APP-24');
