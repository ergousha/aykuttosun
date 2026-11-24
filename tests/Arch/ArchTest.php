<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Pest\Arch\Repositories\ObjectsRepository;
use Tests\Support\ArchRules;
use Tests\Support\PhpSource;

/*
| Mimari kurallar – TG-TST-08, TG-ARC-01, TG-CFG-03.
| Belirteç taramasıyla uygulanan kurallar Tests\Support\ArchRules'tadır; atlatma örnekleriyle sınanmaları
| tests/Arch/ArchRulesTest.php'dedir.
*/

// Pest arch, taradığı tüm dosyaların çözümlemesini süreç boyunca tekil bir depoda saklar (~100 MB). bin/test
// takımların hepsini tek süreçte koştuğundan, arkadan gelen Feature testleri 256 MB sınırına dayanıyordu;
// dosya bitince depo bırakılır (K-C3-08).
afterAll(function (): void {
    Closure::bind(static function (): void {
        ObjectsRepository::$instance = null;
    }, null, ObjectsRepository::class)();
    gc_collect_cycles();
});

arch('Laravel düzeni')
    ->preset()->laravel()
    // Panel sağlayıcıları Filament adlandırmasıyla (…PanelProvider) App\Providers\Filament altındadır.
    // Plan gereği enum'lar modüllerinin yanında durur (App\Domain\…, App\Filament\NavigationGroup).
    ->ignoring(['App\Providers\Filament', 'App\Domain', 'App\Filament']);

arch('PHP ön ayarı')
    ->preset()->php();

arch('güvenlik ön ayarı')
    ->preset()->security();

arch('dış süreç başlatan API\'ler kullanılmaz')
    ->expect('App')
    ->not->toUse([
        Process::class,
        'Illuminate\Process',
        'Symfony\Component\Process',
    ])
    ->group('TG-TST-08', 'TG-ARC-01');

// Pest kuralı yalnızca App\ sınıflarını görür; routes/console.php, bootstrap ve config de taranır.
test('Process API\'si hiçbir uygulama dosyasında kullanılmaz', function (): void {
    expect(ArchRules::processUsages(PhpSource::files(ArchRules::APPLICATION_SOURCES)))->toBe([]);
})->group('TG-TST-08', 'TG-ARC-01');

// Çalışma zamanı karşılığı: tests/Feature/Altyapi/ScheduleTest.php (tüm olaylar CallbackEvent).
test('zamanlanmış işler Schedule::command veya Schedule::exec ile tanımlanmaz', function (): void {
    expect(ArchRules::processScheduling(PhpSource::files(ArchRules::APPLICATION_SOURCES)))->toBe([]);
})->group('TG-TST-08', 'TG-ARC-01');

// Not: Pest'in `expect([...])->not->toBeUsed()` denetimi fonksiyonları function_exists() ile tanır;
// disable_functions ile kapatılan fonksiyonlar "yok" sayıldığından bu kural belirteç taramasıyla yapılır.
test('kapalı fonksiyonlar ve backtick hiçbir uygulama dosyasında çağrılmaz', function (): void {
    expect(ArchRules::forbiddenFunctionCalls(PhpSource::files(ArchRules::APPLICATION_SOURCES)))->toBe([]);
})->group('TG-TST-08', 'TG-ARC-01');

test('env() yalnızca config/ altında çağrılır', function (): void {
    $sources = array_values(array_filter(
        PhpSource::files([...ArchRules::APPLICATION_SOURCES, 'lang']),
        fn (string $file): bool => ! str_contains($file, '/config/') && ! str_ends_with($file, '.blade.php'),
    ));

    expect(PhpSource::functionCalls($sources, ['env']))->toBe([]);
})->group('TG-TST-08', 'TG-CFG-03');

test('Blade şablonlarında env() ve kapalı fonksiyonlar çağrılmaz', function (): void {
    $templates = array_values(array_filter(
        PhpSource::files(['resources/views']),
        fn (string $file): bool => str_ends_with($file, '.blade.php'),
    ));

    expect(ArchRules::bladeCalls($templates))->toBe([]);
})->group('TG-TST-08', 'TG-CFG-03');

arch('denetleyiciler veritabanına doğrudan erişmez')
    ->expect('App\Http\Controllers')
    ->not->toUse([
        DB::class,
        Schema::class,
        'Illuminate\Database',
        'DB',
    ])
    ->group('TG-TST-08');

test('denetleyiciler sorgu yazmaz (sorgular model scope veya Domain sorgu sınıflarındadır)', function (): void {
    expect(ArchRules::controllerQueries(PhpSource::files(['app/Http/Controllers'])))->toBe([]);
})->group('TG-TST-08');
