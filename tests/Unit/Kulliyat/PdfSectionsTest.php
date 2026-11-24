<?php

declare(strict_types=1);

use App\Domain\Kulliyat\PdfSections;
use App\Domain\Pdf\PdfDraft;

function pdfSectionsHeading(string $text, int $level = 2): array
{
    return ['type' => 'heading', 'data' => ['level' => $level, 'text' => $text]];
}

function pdfSectionsParagraph(string $text): array
{
    return ['type' => 'paragraph', 'data' => ['text' => $text]];
}

test('PDF bölümleri H2 bölüm başlıklarıyla açılır; başlıksız giriş başta kalır, H3 bölüm içinde kalır', function (): void {
    $draft = new PdfDraft('İhsan', [
        pdfSectionsParagraph('Takdim.'),
        pdfSectionsHeading('Giriş'),
        pdfSectionsParagraph('Birinci.'),
        pdfSectionsHeading('Alt başlık', 3),
        pdfSectionsHeading('Sonuç'),
    ]);

    expect(PdfSections::blocks($draft))->toBe([
        pdfSectionsParagraph('Takdim.'),
        pdfSectionsHeading('Giriş'),
        pdfSectionsParagraph('Birinci.'),
        pdfSectionsHeading('Alt başlık', 3),
        pdfSectionsHeading('Sonuç'),
    ])->and(PdfSections::titles($draft))->toBe(['Giriş', 'Sonuç']);
})->group('TG-APP-09');

test('H2 yoksa H3 başlıklar bölüm başlığına yükseltilir; hiç başlık yoksa metin tek bölümdür', function (): void {
    $onlySubheadings = new PdfDraft('Kalbin Huzuru', [
        pdfSectionsHeading('1.1 Birinci', 3),
        pdfSectionsParagraph('Metin.'),
        pdfSectionsHeading('1.2 İkinci', 3),
    ], 2, ['uyarı']);

    expect(PdfSections::titles($onlySubheadings))->toBe(['1.1 Birinci', '1.2 İkinci'])
        ->and(PdfSections::blocks(new PdfDraft('Başlıksız', [pdfSectionsParagraph('Yalnız metin.')])))
        ->toBe([pdfSectionsParagraph('Yalnız metin.')]);
})->group('TG-APP-09');

test('boş bölüm başlığı atlanır', function (): void {
    expect(PdfSections::blocks(new PdfDraft('X', [pdfSectionsHeading('  '), pdfSectionsParagraph('Metin.')])))
        ->toBe([pdfSectionsParagraph('Metin.')]);
})->group('TG-APP-09');
