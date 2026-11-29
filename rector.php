<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

return RectorConfig::configure()
    ->withPaths([
        __DIR__.'/app',
        __DIR__.'/bootstrap/app.php',
        __DIR__.'/config',
        __DIR__.'/database',
        __DIR__.'/routes',
        __DIR__.'/tests',
    ])
    ->withSkip([
        __DIR__.'/database/legacy',
    ])
    // Önbellek, bin/_lib.sh'nin bağladığı Docker birimindedir (/rector-cache). Depo içinde tutulduğunda Docker
    // Desktop'ın virtiofs paylaşımı bu dosyalarda kilitleniyor ve :8080 dahil tüm bağlamayı donduruyordu (K-DE-07).
    ->withCache(is_dir('/rector-cache') && is_writable('/rector-cache') ? '/rector-cache/'.md5(__DIR__) : __DIR__.'/.rector-cache')
    ->withPhpSets()
    ->withComposerBased(laravel: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        earlyReturn: true,
    );
