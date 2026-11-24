<?php

declare(strict_types=1);

use App\Domain\Sayings\DuplicateDetector;
use App\Domain\Sayings\SayingImport;

test('yapıştırılan metinde her satır bir sözdür; boş satır, madde işareti ve saran tırnaklar atılır', function (): void {
    $lines = SayingImport::fromText("\u{FEFF}Niyet kalbin kıblesidir.\n\n- Özlem vuslatın anahtarıdır.\r\n2) “Beklentiler nasibin önünde duvardır.”\n   …   \n• Zaman zât’ın zuhûrata teşrifidir.");

    expect($lines)->toBe([
        ['line' => 1, 'text' => 'Niyet kalbin kıblesidir.'],
        ['line' => 3, 'text' => 'Özlem vuslatın anahtarıdır.'],
        ['line' => 4, 'text' => 'Beklentiler nasibin önünde duvardır.'],
        ['line' => 6, 'text' => 'Zaman zât’ın zuhûrata teşrifidir.'],
    ]);
})->group('TG-APP-11');

test('CSV: başlıklı sütun, ayraç sezgisi, tırnaklı alanlar', function (): void {
    $csv = "\u{FEFF}sıra;Söz;not\n1;\"Niyet; kalbin \"\"kıblesi\"\"dir.\";a\n2;Özlem vuslatın anahtarıdır.;b\n3;;c\n";

    expect(SayingImport::fromCsv($csv))->toBe([
        ['line' => 2, 'text' => 'Niyet; kalbin "kıblesi"dir.'],
        ['line' => 3, 'text' => 'Özlem vuslatın anahtarıdır.'],
    ]);
})->group('TG-APP-11');

test('CSV: başlıksız dosyada ilk sütun, çok satırlı tırnaklı alan, virgül ve sekme ayraçları', function (): void {
    expect(SayingImport::fromCsv("\"Birinci\nsatır\",x\r\nİkinci söz,y"))->toBe([
        ['line' => 1, 'text' => "Birinci\nsatır"],
        ['line' => 3, 'text' => 'İkinci söz'],
    ])->and(SayingImport::fromCsv("metin\tkaynak\nTek söz\tx"))->toBe([['line' => 2, 'text' => 'Tek söz']])
        ->and(SayingImport::fromCsv('Yalnızca söz'))->toBe([['line' => 1, 'text' => 'Yalnızca söz']])
        ->and(SayingImport::fromCsv(''))->toBe([]);
});

test('en çok 500 satır okunur', function (): void {
    $text = implode("\n", array_map(fn (int $i): string => 'Söz numarası '.$i, range(1, 600)));

    expect(SayingImport::fromText($text))->toHaveCount(SayingImport::MAX_LINES);
});

test('önizleme havuzdaki ve aynı aktarımdaki tekrarları işaretler', function (): void {
    $lines = SayingImport::fromText("Niyet kalbin kıblesidir\nYepyeni bir söz burada\nyepyeni bir söz burada!\nÖzlem vuslatın anahtarıdırr");
    $preview = SayingImport::preview($lines, [5 => 'Niyet kalbin kıblesidir.', 6 => 'Özlem vuslatın anahtarıdır.'], new DuplicateDetector(0.9));

    expect($preview)->toHaveCount(4)
        ->and($preview[0]->isDuplicate())->toBeTrue()
        ->and($preview[0]->warning())->toBe('Aynısı var: #5')
        ->and($preview[1]->isDuplicate())->toBeFalse()
        ->and($preview[1]->warning())->toBeNull()
        ->and($preview[2]->duplicateOfLine)->toBe(2)
        ->and($preview[2]->warning())->toBe('2. satırın tekrarı')
        ->and($preview[3]->warning())->toStartWith('%9')->toEndWith('benzer: #6');
})->group('TG-APP-11');
