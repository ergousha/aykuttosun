<?php

declare(strict_types=1);

use Tests\Support\CoverageGate;

function cloverXml(array $files): string
{
    $xml = '<?xml version="1.0"?><coverage><project>';

    foreach ($files as $name => $lines) {
        $xml .= '<file name="'.$name.'">';

        foreach ($lines as $number => $count) {
            $xml .= '<line num="'.$number.'" type="stmt" count="'.$count.'"/>';
        }

        $xml .= '<line num="99" type="method" name="x" count="0"/></file>';
    }

    return $xml.'</project></coverage>';
}

test('birden çok Clover çıktısı satır bazında birleştirilir', function (): void {
    $gate = new CoverageGate('/depo');
    $gate->addCloverXml(cloverXml(['/depo/app/Domain/A.php' => [1 => 1, 2 => 0, 3 => 0, 4 => 0]]));
    $gate->addCloverXml(cloverXml(['/depo/app/Domain/A.php' => [1 => 0, 2 => 3, 3 => 0, 4 => 0]]));

    expect($gate->summary('app/Domain/'))->toBe(['covered' => 2, 'total' => 4, 'percent' => 50.0]);
})->group('TG-TST-02');

test('app/ dışındaki dosyalar ve stmt olmayan satırlar sayılmaz', function (): void {
    $gate = new CoverageGate('/depo/');
    $gate->addCloverXml(cloverXml([
        '/depo/app/Models/User.php' => [1 => 1],
        '/depo/tests/Support/X.php' => [1 => 0, 2 => 0],
        '/baska/app/Y.php' => [1 => 0],
    ]));

    expect($gate->summary())->toBe(['covered' => 1, 'total' => 1, 'percent' => 100.0]);
})->group('TG-TST-02');

test('genel %80 ve app/Domain %90 eşiği ayrı ayrı denetlenir', function (): void {
    $gate = new CoverageGate('/depo');
    $gate->addCloverXml(cloverXml([
        '/depo/app/Domain/A.php' => array_fill(1, 10, 1) + [11 => 0, 12 => 0],
        '/depo/app/Support/B.php' => array_fill(1, 30, 1),
    ]));

    $failures = $gate->failures(['app/' => 80.0, 'app/Domain/' => 90.0]);

    expect($failures)->toHaveCount(1)
        ->and($failures[0])->toStartWith('app/Domain/ kapsamı %83.33')
        ->and(array_keys($gate->weakestFiles()))->toBe(['app/Domain/A.php']);
})->group('TG-TST-02');

test('olmayan kapsam dosyası açık bir hata verir', function (): void {
    expect(fn () => new CoverageGate('/depo')->addCloverFile('/yok/clover.xml'))
        ->toThrow(RuntimeException::class, 'Kapsam dosyası bulunamadı');
})->group('TG-TST-02');
