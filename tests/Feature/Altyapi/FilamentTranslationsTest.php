<?php

declare(strict_types=1);

use Illuminate\Support\Arr;

/*
| Filament'in Türkçe dil dosyalarında eksik anahtar kalmaz (docs/kararlar.md K-CD-12): eksik anahtar ekran
| okuyucuya ve arayüze ham anahtar olarak ("filament-tables::table.reordering.position") düşer. Eksikler
| lang/vendor/<ad alanı>/tr/ altında tamamlanır; Laravel bunları paketin tr dosyasının üzerine birleştirir.
*/

/** Paket dizini → çeviri ad alanı (her paketin ServiceProvider'ındaki ad). */
const FILAMENT_TRANSLATION_NAMESPACES = [
    'actions' => 'filament-actions',
    'filament' => 'filament-panels',
    'forms' => 'filament-forms',
    'infolists' => 'filament-infolists',
    'notifications' => 'filament-notifications',
    'query-builder' => 'filament-query-builder',
    'schemas' => 'filament-schemas',
    'support' => 'filament',
    'tables' => 'filament-tables',
    'widgets' => 'filament-widgets',
];

/**
 * Bilerek İngilizce bırakılan anahtarlar (boş: hepsi çevrildi). Biçim: "ad-alanı::grup.anahtar" => gerekçe.
 *
 * @var array<string, string>
 */
const FILAMENT_TRANSLATION_IGNORED = [];

/**
 * Yer tutucusunu bilerek kullanmayan Türkçe metinler. Biçim: "ad-alanı::grup.anahtar" => gerekçe.
 *
 * @var array<string, string>
 */
const FILAMENT_PLACEHOLDER_EXEMPT = [
    'filament-actions::delete.multiple.modal.heading' => 'Filament\'in Türkçe dosyası ":label" eklenince anlamın bozulduğunu not ederek atar ("Seçilenleri sil").',
];

/**
 * @return list<array{0: string, 1: string, 2: string}> ad alanı, grup, İngilizce dosya yolu
 */
function filamentEnglishFiles(): array
{
    $files = [];

    foreach (FILAMENT_TRANSLATION_NAMESPACES as $package => $namespace) {
        $root = base_path('vendor/filament/'.$package.'/resources/lang/en');

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS)) as $file) {
            if ($file instanceof SplFileInfo && $file->getExtension() === 'php') {
                $group = substr($file->getPathname(), strlen($root) + 1, -4);
                $files[] = [$namespace, $group, $file->getPathname()];
            }
        }
    }

    return $files;
}

test('Filament paketlerinin her İngilizce anahtarı Türkçede de vardır ve aynı yer tutucuları taşır', function (): void {
    $translator = app('translator');
    $missing = [];
    $placeholders = [];
    $checked = 0;

    foreach (filamentEnglishFiles() as [$namespace, $group, $path]) {
        /** @var array<string, mixed> $english */
        $english = require $path;

        foreach (Arr::dot($english) as $key => $value) {
            $id = $namespace.'::'.$group.'.'.$key;

            if (! is_string($value) || isset(FILAMENT_TRANSLATION_IGNORED[$id])) {
                continue;
            }

            $checked++;

            if (! $translator->hasForLocale($id, 'tr')) {
                $missing[] = $id;

                continue;
            }

            $turkish = $translator->get($id, [], 'tr');
            // ":Label" Laravel'in büyük harfle başlatan biçimidir; ad aynıdır.
            preg_match_all('/:[a-z_]+/i', mb_strtolower($value), $expected);
            preg_match_all('/:[a-z_]+/i', mb_strtolower(is_string($turkish) ? $turkish : ''), $actual);

            if (array_diff($expected[0], $actual[0]) !== [] && ! isset(FILAMENT_PLACEHOLDER_EXEMPT[$id])) {
                $placeholders[] = $id;
            }
        }
    }

    expect($checked)->toBeGreaterThan(500)
        ->and($missing)->toBe([])
        ->and($placeholders)->toBe([]);
})->group('TG-TST-10', 'TG-APP-07');

test('ekran okuyucu metinleri Türkçedir: tablo sıralama, blok taşıma, seçim kutusu, genel arama', function (): void {
    app()->setLocale('tr');

    expect(__('filament-tables::table.reordering.position', ['label' => 'Söz', 'position' => 2, 'count' => 5]))->toBe('Söz, 5 içinde 2. sırada.')
        ->and(__('filament-tables::table.actions.move_record_up.label', ['label' => 'Söz']))->toBe('Söz yukarı taşı')
        ->and(__('filament-forms::components.builder.reordering.moved', ['label' => 'Paragraf', 'position' => 1, 'count' => 3]))->toBe('Paragraf, 3 içinde 1. sıraya taşındı')
        ->and(__('filament-forms::components.select.search_label'))->toBe('Ara')
        ->and(__('filament-forms::components.select.placeholder'))->toBe(trans('filament-forms::components.select.placeholder', [], 'tr'))
        ->and(__('filament-panels::global-search.results_label'))->toBe('Genel arama sonuçları');
})->group('TG-TST-10', 'TG-APP-07');
