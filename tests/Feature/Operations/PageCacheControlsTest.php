<?php

declare(strict_types=1);

use App\Domain\Audit\AuditAction;
use App\Domain\Content\ContentType;
use App\Domain\Events\EventMedium;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Operations\OperationSettings;
use App\Filament\Pages\SiteSettings;
use App\Models\AuditLog;
use App\Models\Concerns\BumpsPageCache;
use App\Models\ContactChannel;
use App\Models\DailyWisdomEntry;
use App\Models\EventRegistration;
use App\Models\HomeFeaturedItem;
use App\Models\Menu;
use App\Models\MenuItem;
use App\Models\Setting;
use App\Models\User;
use App\Support\Content\ContentModels;
use App\Support\Events\CapacityGuard;
use App\Support\PageCache\PageCache;
use Database\Factories\EventFactory;
use Database\Seeders\Modules\OperasyonSeeder;
use Database\Seeders\Modules\SiteShellSeeder;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\Support\Content\ContentFixtures;
use Tests\Support\Media\CreatesMedia;

/*
| Tam sayfa önbelleği yönetimi (TG-APP-24, docs/kararlar.md K-D3-05): Admin ayarıyla açılıp kapanır, "Önbelleği
| temizle" bütün sayfaları yeniden ürettirir; siteye yansıyan her kayıt (içerik, menü, ayar, medya, etkinlik ve
| başvuru, vitrin, takvim) sürümü artırır.
*/

beforeEach(function (): void {
    Filament::setCurrentPanel('panel');
    $this->seed(SiteShellSeeder::class);
});

test('ayar kapalıyken sayfalar önbelleğe alınmaz; açılınca yeniden alınır', function (): void {
    ContentFixtures::make(ContentType::Makale, 'Önbellek Ayarı');
    $this->get('/makaleler')->assertHeader('X-Page-Cache', 'MISS');
    $this->get('/makaleler')->assertHeader('X-Page-Cache', 'HIT');

    settings()->set(OperationSettings::PAGE_CACHE_ENABLED, false);

    // Kapalıyken her istek üretilir (hiç HIT yok); ayar yalnızca saklarken okunur.
    $this->get('/makaleler')->assertOk()->assertHeader('X-Page-Cache', 'MISS');
    $this->get('/makaleler')->assertOk()->assertHeader('X-Page-Cache', 'MISS');
    expect(app(PageCache::class)->enabled())->toBeFalse();

    settings()->set(OperationSettings::PAGE_CACHE_ENABLED, true);

    $this->get('/makaleler')->assertHeader('X-Page-Cache', 'MISS');
    $this->get('/makaleler')->assertHeader('X-Page-Cache', 'HIT');
})->group('TG-APP-24');

test('yapılandırma anahtarı (PAGE_CACHE_ENABLED=false) ayardan önce gelir', function (): void {
    config(['page-cache.enabled' => false]);
    settings()->set(OperationSettings::PAGE_CACHE_ENABLED, true);

    expect(app(PageCache::class)->enabled())->toBeFalse();
})->group('TG-APP-24');

test('Admin önbelleği Site › Ayarlar\'dan kapatır ve açar', function (): void {
    $this->seed(OperasyonSeeder::class);
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(SiteSettings::class)
        ->assertSet('data.page_cache_enabled', true)
        ->set('data.page_cache_enabled', false)
        ->call('save')
        ->assertHasNoFormErrors();

    expect(settings()->bool(OperationSettings::PAGE_CACHE_ENABLED, true))->toBeFalse()
        ->and(AuditLog::query()->latest('id')->value('summary')['settings'] ?? [])->toContain(OperationSettings::PAGE_CACHE_ENABLED);

    Livewire::test(SiteSettings::class)->assertSet('data.page_cache_enabled', false);
})->group('TG-APP-24');

test('"Önbelleği temizle" sürümü artırır, denetim kaydı yazar; Editör göremez', function (): void {
    ContentFixtures::make(ContentType::Makale, 'Temizlenecek');
    $this->get('/makaleler')->assertHeader('X-Page-Cache', 'MISS');
    $this->get('/makaleler')->assertHeader('X-Page-Cache', 'HIT');
    $before = app(PageCache::class)->version();

    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(SiteSettings::class)
        ->callAction('clearPageCache')
        ->assertNotified('Sayfa önbelleği temizlendi');

    expect(app(PageCache::class)->version())->toBe($before + 1)
        ->and(AuditLog::query()->where('action', AuditAction::Update)->latest('id')->value('summary'))->toBe(['page_cache' => 'cleared']);

    auth()->logout();
    $this->flushSession();
    $this->get('/makaleler')->assertHeader('X-Page-Cache', 'MISS');

    $this->actingAs(User::factory()->editor()->create());
    Livewire::test(SiteSettings::class)->assertForbidden();
})->group('TG-APP-24', 'TG-SEC-06');

test('siteye yansıyan her model kaydı sürümü artırır', function (): void {
    $models = [Menu::class, MenuItem::class, ContactChannel::class, Setting::class, HomeFeaturedItem::class, DailyWisdomEntry::class];

    foreach (ContentType::cases() as $type) {
        $models[] = app(ContentModels::class)->classFor($type);
    }

    foreach ($models as $class) {
        expect(class_uses_recursive((string) $class))->toContain(BumpsPageCache::class);
    }
})->group('TG-APP-24');

test('her içerik türünün kaydı, silinmesi ve geri yüklenmesi önbelleği yeniler', function (ContentType $type): void {
    $cache = app(PageCache::class);

    $before = $cache->version();
    $record = ContentFixtures::make($type, 'Önbellek '.$type->label());
    expect($cache->version())->toBeGreaterThan($before);

    $before = $cache->version();
    $record->delete();
    expect($cache->version())->toBeGreaterThan($before);

    $before = $cache->version();
    $record->restore();
    expect($cache->version())->toBeGreaterThan($before);
})->with(ContentType::cases())->group('TG-APP-24');

test('görünen içerikte kullanılan medyanın kaydı ve başvuru onayı önbelleği yeniler', function (): void {
    Storage::fake('media');
    $cache = app(PageCache::class);
    $article = ContentFixtures::make(ContentType::Makale, 'Kapaklı');
    $media = CreatesMedia::make(MediaType::Image);
    $article->syncMedia(MediaRole::Cover, $media);

    $before = $cache->version();
    $media->update(['alt' => 'Yeni alt metin']);
    expect($cache->version())->toBeGreaterThan($before);

    $event = ContentFixtures::make(ContentType::Etkinlik, 'Zoom Dersi', attributes: [
        'medium' => EventMedium::Zoom,
        'zoom_url' => EventFactory::ZOOM_URL,
        'capacity' => 10,
    ]);
    $registration = EventRegistration::factory()->for($event)->create();

    $before = $cache->version();
    app(CapacityGuard::class)->approve($registration);
    expect($cache->version())->toBeGreaterThan($before);
})->group('TG-APP-24');
