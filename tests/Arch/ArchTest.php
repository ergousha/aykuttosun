<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Schema;
use Tests\Support\PhpSource;

/*
| Mimari kurallar – TG-TST-08, TG-ARC-01, TG-CFG-03.
*/

const FORBIDDEN_FUNCTIONS = ['exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'symlink', 'link'];

/** Uygulama kodu sayılan, sınıf dışı dosyaları da içeren dizinler. */
const APPLICATION_SOURCES = ['app', 'bootstrap/app.php', 'bootstrap/providers.php', 'config', 'database', 'routes', 'resources/views'];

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

// Not: Pest'in `expect([...])->not->toBeUsed()` denetimi fonksiyonları function_exists() ile tanır;
// disable_functions ile kapatılan fonksiyonlar "yok" sayıldığından bu kural belirteç taramasıyla yapılır.
test('kapalı fonksiyonlar ve backtick hiçbir uygulama dosyasında çağrılmaz', function (): void {
    $findings = PhpSource::functionCalls(PhpSource::files(APPLICATION_SOURCES), FORBIDDEN_FUNCTIONS);

    expect($findings)->toBe([]);
})->group('TG-TST-08', 'TG-ARC-01');

test('env() yalnızca config/ altında çağrılır', function (): void {
    $sources = array_values(array_filter(
        PhpSource::files([...APPLICATION_SOURCES, 'lang']),
        fn (string $file): bool => ! str_contains($file, '/config/') && ! str_ends_with($file, '.blade.php'),
    ));

    expect(PhpSource::functionCalls($sources, ['env']))->toBe([]);
})->group('TG-TST-08', 'TG-CFG-03');

test('Blade şablonlarında env() ve kapalı fonksiyonlar çağrılmaz', function (): void {
    $pattern = '/(?<![\w>:$\\\\])('.implode('|', ['env', ...FORBIDDEN_FUNCTIONS]).')\s*\(/i';
    $findings = [];

    foreach (PhpSource::files(['resources/views']) as $file) {
        if (preg_match_all($pattern, (string) file_get_contents($file), $matches) > 0) {
            $findings[] = basename($file).': '.implode(', ', array_unique($matches[1]));
        }
    }

    expect($findings)->toBe([]);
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
    $findings = PhpSource::methodCalls(PhpSource::files(['app/Http/Controllers']), [
        '/^query$/',
        '/^(or)?where/',
        '/^(left|right|cross)?join/',
        '/^(order|group)by/',
        '/^having/',
        '/raw$/',
        '/^select/',
    ]);

    expect($findings)->toBe([]);
})->group('TG-TST-08');
