<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Symfony\Component\Finder\Finder;

/*
| Yapılandırma yorumlarında, betiklerde ve belgelerde adı geçen her Artisan komutu gerçekten vardır (TG-TST-10):
| config/filesystems.php bir süre var olmayan `media:prepare` komutunu gösteriyordu.
*/

test('belgelerde ve yorumlarda geçen Artisan komutları kayıtlıdır', function (): void {
    $files = Finder::create()->files()->in([base_path('config'), base_path('app'), base_path('routes'), base_path('bin'), base_path('docs'), resource_path('stubs')])
        ->append([base_path('README.md'), base_path('CONTRIBUTING.md'), base_path('Makefile')]);

    $mentioned = [];

    foreach ($files as $file) {
        preg_match_all('/(?:php artisan|bin\/artisan) ([a-z][a-z0-9:_-]+)/', $file->getContents(), $matches);

        foreach ($matches[1] as $command) {
            $mentioned[$command][] = $file->getRelativePathname() ?: $file->getFilename();
        }
    }

    $registered = array_keys(Artisan::all());
    $missing = array_diff_key($mentioned, array_flip($registered));

    expect($mentioned)->toHaveKey('app:prepare-directories')
        ->and($missing)->toBe([]);
})->group('TG-TST-10');
