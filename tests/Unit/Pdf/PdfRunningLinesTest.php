<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockRenderer;
use App\Domain\Blocks\BlockType;
use App\Domain\Kulliyat\PdfSections;
use App\Domain\Pdf\PdfDraft;
use App\Domain\Pdf\PdfDrafter;
use Tests\Support\Media\MediaFixtures;
use Tests\Support\Pdf\TextPdf;

/*
| Sayfa üst/alt bilgisi sezgisi gövdeyi silmez (K-CD-02); sayfa sayfa yeniden başlayan dipnotlar belge boyunca
| yeniden numaralanır (K-CD-01). PDF'ler TextPdf ile üretilir (doğrulayıcının Chrome PDF'lerindeki durumlar).
*/

beforeEach(function (): void {
    $this->fixtures = new MediaFixtures;
});

afterEach(function (): void {
    $this->fixtures->cleanup();
});

/**
 * @param  list<list<string|array{0: string, 1: float|int}>>  $pages
 */
function draftFromPages(MediaFixtures $fixtures, array $pages, string $name): PdfDraft
{
    return (new PdfDrafter)->fromFile($fixtures->write($name.'.pdf', TextPdf::make($pages)), $name);
}

/**
 * @return array<string, int>
 */
function blockCounts(PdfDraft $draft): array
{
    return array_count_values(array_column($draft->blocks, 'type'));
}

test('her sayfanın başındaki numaralı başlık ve altındaki aynı besmele satırı atılmaz; eser taslağı bölümlere ayrılır', function (): void {
    $pages = [];

    for ($page = 1; $page <= 6; $page++) {
        $pages[] = [
            ...($page === 1 ? [['Pencereler', 24]] : []),
            [$page.'. Pencere', 18],
            'Bismillâhirrahmânirrahîm',
            '',
            'Pencere '.$page.' metninin ilk paragrafi uzun bir satirla baslar ve sayfayi doldurur, devam',
            'eder ve burada noktayla biter.',
            '',
            'Pencere '.$page.' metninin ikinci paragrafi da uzunca yazilmis bir satirdir ve sürüp gider,',
            'kisa bir satirla son bulur.',
        ];
    }

    $draft = draftFromPages($this->fixtures, $pages, 'pencereler');
    $headings = array_column(array_column($draft->blocksOfType(BlockType::Heading), 'data'), 'text');

    expect($draft->title)->toBe('Pencereler')
        ->and($headings)->toBe(['1. Pencere', '2. Pencere', '3. Pencere', '4. Pencere', '5. Pencere', '6. Pencere'])
        ->and(substr_count($draft->plainText(), 'Bismillâhirrahmânirrahîm'))->toBe(6)
        ->and(blockCounts($draft))->toBe(['heading' => 6, 'paragraph' => 18])
        ->and($draft->warnings)->toBe([])
        ->and(PdfSections::titles($draft))->toBe($headings);
})->group('TG-APP-09', 'TG-TST-10');

test('elli sayfa: bölüm başlıkları ve her paragrafın aynı son satırı korunur', function (): void {
    $pages = [];

    for ($page = 1; $page <= 50; $page++) {
        $lines = $page === 1 ? [['Elli Sayfalik Kitap', 24]] : [];
        $lines[] = ['Bölüm '.$page.': Konu', 16];

        for ($paragraph = 1; $paragraph <= 9; $paragraph++) {
            $lines[] = 'Sayfa '.$page.' paragraf '.$paragraph.' metni burada uzunca yazilmis bir satirla baslar ve';
            $lines[] = 'sürer; ikinci satir da sayfayi doldurmaya yetecek kadar uzun tutulmus bir satir olarak.';
            $lines[] = 'Bu cümle her paragrafin sonunda aynen tekrar eder.';
            $lines[] = '';
        }

        $pages[] = $lines;
    }

    $draft = draftFromPages($this->fixtures, $pages, 'elli-sayfa');
    $paragraphs = array_column(array_column($draft->blocksOfType(BlockType::Paragraph), 'data'), 'text');

    expect(blockCounts($draft))->toBe(['heading' => 50, 'paragraph' => 450])
        ->and(array_filter($paragraphs, static fn (string $text): bool => ! str_ends_with($text, 'Bu cümle her paragrafin sonunda aynen tekrar eder.')))->toBe([])
        ->and($draft->warnings)->toBe([])
        ->and(PdfSections::titles($draft))->toHaveCount(50);
})->group('TG-APP-09', 'TG-TST-10');

test('iki sayfalı dipnotlu PDF: yalnızca numarası farklı dipnotlar atılmaz, belge boyunca yeniden numaralanır', function (): void {
    $pages = [];

    for ($page = 1; $page <= 2; $page++) {
        $pages[] = [
            'Sayfa '.$page.' metni bir dipnot gönderir[1] ve ikinci bir dipnot da gönderir[2], cümle',
            'burada noktayla biter.',
            '',
            '[1] Ayni kaynak, s. '.(10 + $page).'.',
            '[2] Ikinci kaynak, s. '.(20 + $page).'.',
        ];
    }

    $draft = draftFromPages($this->fixtures, $pages, 'dipnotlu');
    $html = (new BlockRenderer)->render($draft->blocks);

    expect(array_column($draft->blocks, 'data'))->toBe([
        ['text' => 'Sayfa 1 metni bir dipnot gönderir[1] ve ikinci bir dipnot da gönderir[2], cümle burada noktayla biter.'],
        ['number' => 1, 'text' => 'Ayni kaynak, s. 11.'],
        ['number' => 2, 'text' => 'Ikinci kaynak, s. 21.'],
        ['text' => 'Sayfa 2 metni bir dipnot gönderir[3] ve ikinci bir dipnot da gönderir[4], cümle burada noktayla biter.'],
        ['number' => 3, 'text' => 'Ayni kaynak, s. 12.'],
        ['number' => 4, 'text' => 'Ikinci kaynak, s. 22.'],
    ])
        ->and($draft->warnings)->toBe(['Dipnot numaraları sayfa sayfa yeniden başladığı için dipnotlar belge boyunca 1\'den yeniden numaralandı; göndermeleri gözden geçirin.'])
        ->and($html)->toContain('gönderir<sup class="fn-ref"><a id="dipnot-ref-3" href="#dipnot-3">3</a></sup>')
        ->toContain('<li id="dipnot-4">Ikinci kaynak, s. 22.');
})->group('TG-APP-09', 'TG-APP-07', 'TG-TST-10');

test('gerçek üst/alt bilgi atılır ve uyarıda listelenir; cümle ortasında biten sayfada da (başka sayfalarda kanıtlanmışsa)', function (): void {
    $pages = [];

    for ($page = 1; $page <= 4; $page++) {
        $pages[] = [
            'Aykut Tosun · Tefekkür Notlari',
            'Sayfa '.$page.' metninin ilk satiri uzunca yazilmis ve sayfayi bastan sona dolduran bir',
            $page === 2 ? 'satirdir, ikinci satiri ise cümleyi bitirmeden sonraki sayfaya devreder ve' : 'satirdir; ikinci satiri da cümleyi burada noktayla bitirir ve paragraf kapanir.',
            '— '.$page.' —',
        ];
    }

    $draft = draftFromPages($this->fixtures, $pages, 'ust-bilgili');

    expect($draft->plainText())->not->toContain('Tefekkür Notlari')
        ->and($draft->plainText())->toContain('sonraki sayfaya devreder ve Sayfa 3 metninin')
        ->and($draft->warnings)->toBe(['Sayfa üst/alt bilgisi sayılıp her sayfadan atılan satırlar: «Aykut Tosun · Tefekkür Notlari». Metinde eksik görürseniz PDF ile karşılaştırın.']);
})->group('TG-APP-09', 'TG-TST-10');

test('her sayfada tek paragrafın aynı son satırı, cümleyi sürdürebildiği için atılmaz', function (): void {
    $pages = [];

    for ($page = 1; $page <= 4; $page++) {
        $pages[] = [
            'Sayfa '.$page.' paragrafi uzunca yazilmis ve sayfayi bastan sona dolduran bir satirla baslar,',
            'ikinci satirda da sürer ve son satira kadar devam eder ve',
            'Selam ve dua ile.',
        ];
    }

    $draft = draftFromPages($this->fixtures, $pages, 'tek-paragraf');

    expect(substr_count($draft->plainText(), 'Selam ve dua ile.'))->toBe(4)
        ->and($draft->warnings)->toBe([]);
})->group('TG-APP-09', 'TG-TST-10');
