<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;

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
        // ContentType model sınıflarını bilerek dizgi olarak tutar (K-C0-01): modeller Dalga C modüllerinde yazılır,
        // Domain katmanı modellere bağlanmaz (K-C3-09).
        StringClassNameToClassConstantRector::class => [
            __DIR__.'/app/Domain/Content/ContentType.php',
            __DIR__.'/tests/Unit/Content/ContentTypeTest.php',
        ],
    ])
    ->withCache(__DIR__.'/.rector-cache')
    ->withPhpSets()
    ->withComposerBased(laravel: true)
    ->withPreparedSets(
        deadCode: true,
        codeQuality: true,
        typeDeclarations: true,
        earlyReturn: true,
    );
