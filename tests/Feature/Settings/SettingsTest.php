<?php

declare(strict_types=1);

use App\Domain\Settings\Settings;
use App\Models\Setting;
use App\Support\PageCache\PageCache;
use Database\Seeders\SettingsSeeder;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

test('türlü değerler yazılır ve tipli okunur', function (): void {
    $settings = settings();
    $settings->set('site.name', 'Aykut Tosun');
    $settings->set('trash.retention_days', 30);
    $settings->set('page_cache.enabled', false);
    $settings->set('footer.links', ['İletişim' => '/iletisim']);
    $settings->set('oran', 1.5);

    expect(settings('site.name'))->toBe('Aykut Tosun')
        ->and(settings('yok', 'varsayılan'))->toBe('varsayılan')
        ->and($settings->string('trash.retention_days'))->toBe('30')
        ->and($settings->int('trash.retention_days'))->toBe(30)
        ->and($settings->int('site.name', 7))->toBe(7)
        ->and($settings->bool('page_cache.enabled', true))->toBeFalse()
        ->and($settings->bool('yok', true))->toBeTrue()
        ->and($settings->array('footer.links'))->toBe(['İletişim' => '/iletisim'])
        ->and($settings->array('site.name', ['x']))->toBe(['x'])
        ->and($settings->string('footer.links', 'x'))->toBe('x')
        ->and($settings->get('oran'))->toBe(1.5)
        ->and($settings->has('site.name'))->toBeTrue()
        ->and($settings->has('yok'))->toBeFalse()
        ->and($settings->all())->toHaveKeys(['site.name', 'trash.retention_days', 'page_cache.enabled', 'footer.links']);
});

test('dizgi olarak saklanan mantıksal değer yorumlanır', function (): void {
    settings()->set('page_cache.enabled', '1');

    expect(settings()->bool('page_cache.enabled'))->toBeTrue();
});

test('hassas değer veritabanında şifreli durur ve şifreli kalır', function (): void {
    settings()->set('integration.token', 'gizli-anahtar-123', encrypted: true);
    settings()->set('integration.token', 'gizli-anahtar-456');

    $raw = DB::table('settings')->where('key', 'integration.token')->first();

    expect($raw->is_encrypted)->toBe(1)
        ->and($raw->value)->not->toContain('gizli-anahtar')
        ->and(settings('integration.token'))->toBe('gizli-anahtar-456')
        ->and(settings()->all()['integration.token'])->toBe('gizli-anahtar-456');
})->group('TG-CFG-09');

test('değerler önbellekten okunur ve kayıtta önbellek temizlenir', function (): void {
    settings()->set('site.motto', 'Bir');
    expect(settings('site.motto'))->toBe('Bir');

    DB::table('settings')->where('key', 'site.motto')->update(['value' => json_encode('Doğrudan')]);
    expect(app(Settings::class)->get('site.motto'))->toBe('Bir');

    settings()->set('site.motto', 'İki');
    expect(settings('site.motto'))->toBe('İki');

    settings()->forget('site.motto');
    expect(settings('site.motto'))->toBeNull()
        ->and(Setting::query()->where('key', 'site.motto')->exists())->toBeFalse();

    settings()->forget('hiç-olmayan');
});

test('ayar kaydı tam sayfa önbelleğini geçersiz kılar', function (): void {
    $before = app(PageCache::class)->version();

    settings()->set('site.name', 'Yeni');

    expect(app(PageCache::class)->version())->toBeGreaterThan($before);
})->group('TG-APP-24');

test('çözülemeyen değer varsayılana düşer', function (): void {
    Setting::query()->forceCreate(['key' => 'bozuk', 'value' => json_encode('şifresiz ama şifreli işaretli'), 'is_encrypted' => true]);
    Setting::query()->forceCreate(['key' => 'dizi', 'value' => json_encode([1]), 'is_encrypted' => true]);

    Setting::query()->forceCreate(['key' => 'json', 'value' => json_encode(Crypt::encryptString('{yarım')), 'is_encrypted' => true]);

    expect(settings('bozuk', 'v'))->toBe('v')
        ->and(settings('dizi', 'v'))->toBe('v')
        ->and(settings('json', 'v'))->toBe('v');
})->group('TG-CFG-09');

test('ayar tohumu varsayılanları yazar, mevcut değerlere dokunmaz', function (): void {
    settings()->set('site.motto', 'Panelden değiştirildi');

    $this->seed(SettingsSeeder::class);
    $this->seed(SettingsSeeder::class);

    expect(settings('site.name'))->toBe('Aykut Tosun')
        ->and(settings('site.motto'))->toBe('Panelden değiştirildi')
        ->and(settings('site.description'))->toContain('Aykut Tosun')
        ->and(settings()->int('trash.retention_days'))->toBe(30)
        ->and(settings()->int('participants.anonymize_after_months'))->toBe(12)
        ->and(settings()->has('whatsapp.enabled'))->toBeFalse()
        ->and(settings()->has('footer.copyright'))->toBeTrue()
        ->and(Setting::query()->count())->toBe(8);
});

test('eski sitenin sözü tohumla gelir', function (): void {
    $this->seed(SettingsSeeder::class);

    expect(settings('site.motto'))->toBe('İlim, kendinden var olana değil, kendini var edene götürür.');
});

test('ayar tohumu önbellekte kalmış eski değerlere aldanmaz', function (): void {
    settings()->set('site.name', 'Eski');
    expect(settings('site.name'))->toBe('Eski');

    Setting::query()->getQuery()->delete();

    $this->seed(SettingsSeeder::class);

    expect(settings('site.name'))->toBe('Aykut Tosun')
        ->and(Setting::query()->count())->toBe(8);
});
