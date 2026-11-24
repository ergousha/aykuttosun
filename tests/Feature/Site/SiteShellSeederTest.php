<?php

declare(strict_types=1);

use App\Domain\Site\MenuLocation;
use App\Models\ContactChannel;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Support\Site\SiteShell;
use Database\Seeders\Modules\SiteShellSeeder;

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
    foreach ([SiteShell::LOGO_HEADER, SiteShell::OG_IMAGE, SiteShell::APP_ICON, SiteShell::PARTNER_LOGO] as $key) {
        expect(public_path(ltrim(SiteShell::DEFAULTS[$key], '/')))->toBeFile();
    }
});
