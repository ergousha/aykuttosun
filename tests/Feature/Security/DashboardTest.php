<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Audit\AuditLogger;
use App\Filament\Pages\Dashboard;
use App\Filament\Widgets\OverviewStats;
use App\Models\User;
use Filament\Facades\Filament;
use Filament\Widgets\AccountWidget;
use Filament\Widgets\WidgetConfiguration;
use Livewire\Livewire;

test('Özet ekranı boş değildir: hesap bileşeni ve genel durum sayıları', function (): void {
    $admin = User::factory()->admin()->create(['name' => 'Yerel Yönetici']);

    $this->actingAs($admin)->get('/panel')
        ->assertOk()
        ->assertSee('Özet')
        ->assertSee('data-test="panel-ozet"', false)
        ->assertSeeLivewire(AccountWidget::class)
        ->assertSeeLivewire(OverviewStats::class);

    expect(Filament::getPanel('panel')->getPages())->toContain(Dashboard::class);
})->group('TG-APP-05', 'TG-TST-04');

test('Yönetici etkin kullanıcı, bugünkü işlem ve başarısız giriş sayılarını görür', function (): void {
    $admin = User::factory()->admin()->create();
    User::factory()->editor()->create();
    User::factory()->editor()->inactive()->create();
    app(AuditLogger::class)->log(AuditAction::LoginFailed, summary: ['reason' => 'unknown_account']);

    $this->actingAs($admin);

    Livewire::test(OverviewStats::class)
        ->assertSeeInOrder(['Etkin kullanıcı', '2', 'Bugünkü işlem', 'Başarısız giriş', '1']);
})->group('TG-APP-05');

test('sayılar 60 saniye önbellekte tutulur', function (): void {
    $admin = User::factory()->admin()->create();
    $this->actingAs($admin);

    Livewire::test(OverviewStats::class)->assertSeeInOrder(['Etkin kullanıcı', '1']);

    User::factory()->editor()->count(2)->create();
    Livewire::test(OverviewStats::class)->assertSeeInOrder(['Etkin kullanıcı', '1']);

    $this->travel(OverviewStats::CACHE_TTL + 1)->seconds();
    Livewire::test(OverviewStats::class)->assertSeeInOrder(['Etkin kullanıcı', '3']);
})->group('TG-APP-05');

test('editör yalnızca kendi bugünkü işlem sayısını görür', function (): void {
    $editor = User::factory()->editor()->create();
    app(AuditLogger::class)->log(AuditAction::Login, user: $editor);

    $this->actingAs($editor);

    Livewire::test(OverviewStats::class)
        ->assertSee('Bugünkü işlemleriniz')
        ->assertDontSee('Etkin kullanıcı')
        ->assertDontSee('Başarısız giriş');
})->group('TG-APP-05');

test('panel sayfaları ters renkli özel favicon kullanır', function (): void {
    $panelFavicon = public_path('icons/favicon-panel-32.png');
    $siteFavicon = public_path('icons/favicon-32.png');

    expect(is_file($panelFavicon))->toBeTrue()
        ->and(getimagesize($panelFavicon))->toMatchArray([0 => 32, 1 => 32, 2 => IMAGETYPE_PNG])
        ->and(file_get_contents($panelFavicon))->not->toBe(file_get_contents($siteFavicon))
        ->and(Filament::getPanel('panel')->getFavicon())->toBe('/icons/favicon-panel-32.png');

    $this->get('/panel/login')
        ->assertOk()
        ->assertSee('<link rel="icon" href="/icons/favicon-panel-32.png" />', false);

    $admin = User::factory()->admin()->create();

    $this->actingAs($admin)->get('/panel')
        ->assertOk()
        ->assertSee('<link rel="icon" href="/icons/favicon-panel-32.png" />', false);
})->group('TG-APP-05');

test('özet bileşenleri ve veritabanı bildirimleri tembel yüklenmez (K-D3-06)', function (): void {
    $panel = Filament::getPanel('panel');

    expect($panel->hasLazyLoadedDatabaseNotifications())->toBeFalse()
        ->and(OverviewStats::isLazyLoaded())->toBeFalse();

    foreach ($panel->getWidgets() as $widget) {
        $class = $widget instanceof WidgetConfiguration ? $widget->widget : $widget;
        expect($class::isLazyLoaded())->toBeFalse($class.' tembel yüklenmemeli');
    }
})->group('TG-APP-05', 'TG-TST-10');
