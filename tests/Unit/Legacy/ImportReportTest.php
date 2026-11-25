<?php

declare(strict_types=1);

use App\Domain\Legacy\ImportReport;
use App\Domain\Legacy\LegacyType;

/*
| Aktarım raporu (TG-DB-12, TG §12): kaynak ve hedef sayıları tür bazında eşit değilse veya biçim hatası varsa başarısız.
*/

test('eşit sayılar ve hatasız tür başarılıdır; rapor satırları ve Markdown', function (): void {
    $report = new ImportReport(str_repeat('a', 64));
    $articles = $report->result(LegacyType::Article);
    $articles->source = 6;
    $articles->target = 6;
    $articles->created = 5;
    $articles->unchanged = 1;
    $articles->formatChecked = 6;
    $articles->warn('Uyarı');
    $articles->warn('Uyarı');
    $report->result(LegacyType::Media);

    expect($report->ok())->toBeTrue()
        ->and($report->results())->toHaveCount(2)
        ->and($report->results()[0]->type)->toBe(LegacyType::Media)
        ->and($report->rows()[1])->toBe(['Makaleler (makale)', '6', '6', '5', '0', '1', '0', '6 öğe', 'TAMAM'])
        ->and($report->rows()[0][7])->toBe('—')
        ->and($report->messages())->toBe(['failures' => [], 'warnings' => ['Makaleler: Uyarı']])
        ->and($report->toMarkdown('Rapor', '25.11.2026 10:00'))
        ->toContain('# Rapor', '| Makaleler (makale) | 6 | 6 | 5 | 0 | 1 | 0 | 6 öğe | TAMAM |', '## Uyarılar', '- Makaleler: Uyarı', '**kaynak ve hedef eşit, biçim denetimleri geçti.**')
        ->not->toContain('medya denetlenmedi');
})->group('TG-DB-12');

test('sayı farkı veya hata raporu başarısız yapar', function (): void {
    $report = new ImportReport('özet', mediaIncluded: false);
    $poems = $report->result(LegacyType::Poem);
    $poems->source = 12;
    $poems->target = 11;
    $books = $report->result(LegacyType::Book);
    $books->source = 4;
    $books->target = 4;
    $books->fail('İhsan: biçim farkı');
    $books->fail('İhsan: biçim farkı');

    expect($report->ok())->toBeFalse()
        ->and($poems->countsMatch())->toBeFalse()
        ->and($books->ok())->toBeFalse()
        ->and($report->messages()['failures'])->toBe(['Eserler (risaleler): İhsan: biçim farkı', 'Şiirler: kaynakta 12, hedefte 11 kayıt var.'])
        ->and($report->toMarkdown('Rapor', 'şimdi'))->toContain('**medya denetlenmedi (--medyasiz)**', '## Hatalar', '**BAŞARISIZ**')
        ->and(ImportReport::headers())->toHaveCount(9);
})->group('TG-DB-12');
