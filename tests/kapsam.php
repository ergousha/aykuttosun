<?php

declare(strict_types=1);

/*
| Kapsam eşiği (TG-TST-02): genel en az %80, app/Domain en az %90.
| Kullanım: bin/php tests/kapsam.php coverage/unit.xml coverage/feature-a.xml coverage/feature-b.xml coverage/feature-c.xml
| Birden çok Clover dosyası satır bazında birleştirilir (CI'da test-unit + test-component).
*/

use Tests\Support\CoverageGate;

require_once __DIR__.'/Support/CoverageGate.php';

const THRESHOLDS = ['app/' => 80.0, 'app/Domain/' => 90.0];

$files = array_slice($argv, 1);

if ($files === []) {
    fwrite(STDERR, "Kullanım: php tests/kapsam.php <clover.xml> [<clover.xml> ...]\n");
    exit(64);
}

$gate = new CoverageGate(dirname(__DIR__));

foreach ($files as $file) {
    $gate->addCloverFile($file);
}

foreach (THRESHOLDS as $prefix => $minimum) {
    $summary = $gate->summary($prefix);
    printf("%-14s %%%6.2f  (%d/%d satır, eşik %%%s)\n", $prefix, $summary['percent'], $summary['covered'], $summary['total'], $minimum);
}

$failures = $gate->failures(THRESHOLDS);

if ($failures !== []) {
    echo "\nKapsam eşiğin altında (TG-TST-02):\n";

    foreach ($failures as $failure) {
        echo '  - '.$failure."\n";
    }

    echo "\nEn az kapsanan dosyalar:\n";

    foreach ($gate->weakestFiles() as $file => $lines) {
        printf("  %s  %d/%d\n", $file, $lines['covered'], $lines['total']);
    }

    exit(1);
}

echo "Kapsam eşiği karşılandı.\n";
