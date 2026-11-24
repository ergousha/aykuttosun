<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockType;
use App\Domain\Pdf\PdfDraft;
use App\Domain\Pdf\PdfDraftBuilder;
use App\Domain\Pdf\PdfDrafter;
use App\Domain\Pdf\PdfDraftFailed;
use App\Domain\Pdf\PdfLine;
use App\Domain\Pdf\PdfText;
use App\Domain\Pdf\PdfTextExtractor;
use Tests\Support\Media\MediaFixtures;
use Tests\Support\Pdf\TextPdf;

const ORNEK_PDF = __DIR__.'/../../../database/seeders/Support/fixtures/ornek-makale.pdf';

beforeEach(function (): void {
    $this->fixtures = new MediaFixtures;
});

afterEach(function (): void {
    $this->fixtures->cleanup();
});

/**
 * @param  list<list<string>>  $pages
 */
function textOnly(array $pages, ?string $title = null, bool $truncated = false): PdfText
{
    $result = [];

    foreach ($pages as $index => $lines) {
        $result[] = array_map(static fn (string $text): PdfLine => new PdfLine($text, $index + 1), $lines);
    }

    return new PdfText($result, count($pages), $title, $truncated);
}

/**
 * @param  list<array{0: string, 1: float, 2: float, 3: float}>  $lines  metin, x, y, punto
 */
function positioned(array $lines, int $page = 1): array
{
    return array_map(static fn (array $line): PdfLine => new PdfLine($line[0], $page, $line[1], $line[2], $line[3]), $lines);
}

test('örnek PDF başlık, ara başlık, paragraf, liste ve dipnotlara ayrılır', function (): void {
    $draft = (new PdfDrafter)->fromFile(ORNEK_PDF, 'yedek-ad');

    expect($draft->title)->toBe('Tevekkül ve Sabır Üzerine')
        ->and($draft->pageCount)->toBe(2)
        ->and($draft->warnings)->toBe(['Sayfa üst/alt bilgisi sayılıp her sayfadan atılan satırlar: «Aykut Tosun · Örnek Belge». Metinde eksik görürseniz PDF ile karşılaştırın.'])
        ->and($draft->blocks)->toBe([
            ['type' => 'paragraph', 'data' => ['text' => 'İnsan, hayatın her anında bir imtihanla karşı karşıyadır. Kimi zaman bir nimetin şükrüyle, kimi zaman bir sıkıntının sabrıyla sınanır. Bu yazıda tevekkülün ne olduğunu, ne olmadığını ve sabırla nasıl el ele yürüdüğünü sade bir dille ele almaya çalışacağız.']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => '1. Giriş']],
            ['type' => 'paragraph', 'data' => ['text' => 'Tevekkül, kişinin elinden gelen bütün gayreti gösterdikten sonra sonucu Allah\'a bırakmasıdır. Çalışmadan beklemek tevekkül değil, tembelliktir; çalışıp da sonuca razı olmamak ise teslimiyetin eksikliğidir.[1] Gönül, ancak bu iki ucun arasındaki dengeyi bulduğunda huzura erer.']],
            ['type' => 'paragraph', 'data' => ['text' => 'Şöyle bir örnek düşünelim: Çiftçi toprağı sürer, tohumu eker, suyu verir; ama yağmuru indiren, filizi bitiren kendisi değildir. Onun vazifesi sebeplere sarılmak, neticeyi ise Rabbine havale etmektir.']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Sabrın Mertebeleri']],
            ['type' => 'paragraph', 'data' => ['text' => 'Âlimlerimiz sabrı üç kısımda ele alır:']],
            ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Musibetlere karşı sabır,', 'İbadetlere devam etmekte sabır,', 'Günahlardan uzak durmakta sabır.']]],
            ['type' => 'paragraph', 'data' => ['text' => 'Bu üç mertebe, birbirini tamamlayan halkalar gibidir. Musibete sabreden kalp yumuşar; ibadete sebat eden irade güçlenir; günahtan sakınan nefis ise terbiye olur. Böylece insan, ağır yükleri taşıyabilecek bir olgunluğa ulaşır.']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'SONUÇ']],
            ['type' => 'paragraph', 'data' => ['text' => 'Tevekkül ile sabır, ğ ü ş ı ö ç Ğ Ü Ş İ Ö Ç harfleriyle yazılan bu satırlar kadar bizimdir: gündelik hayatın içindedir. Kalbini sebeplere değil, sebeplerin sahibine bağlayan kişi, kaybettiğinde yıkılmaz, kazandığında şımarmaz.']],
            ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Tevekkülün tanımı için klasik tasavvuf eserlerine bakılabilir; burada sade bir özet verilmiştir.']],
        ]);
})->group('TG-APP-09');

test('konum bilgisi olmadan da aynı PDF anlamlı bir taslak verir', function (): void {
    $text = (new PdfTextExtractor)->extract(ORNEK_PDF);
    $plain = array_map(static fn (array $lines): array => array_map(static fn (PdfLine $line): PdfLine => new PdfLine($line->text, $line->page), $lines), $text->pages);

    $draft = (new PdfDraftBuilder)->build(new PdfText($plain, 2));

    expect($draft->title)->toBe('Tevekkül ve Sabır Üzerine')
        ->and(array_column($draft->blocksOfType(BlockType::Heading), 'data'))->toBe([
            ['level' => 2, 'text' => '1. Giriş'],
            ['level' => 2, 'text' => 'Sabrın Mertebeleri'],
            ['level' => 2, 'text' => 'SONUÇ'],
        ])
        ->and($draft->blocksOfType(BlockType::Footnote))->toHaveCount(1)
        ->and($draft->plainText())->toContain('eksikliğidir.[1] Gönül')
        ->and($draft->plainText())->not->toContain('Örnek Belge');
})->group('TG-APP-09');

test('çıkarıcı satırları konum ve puntoyla okur, belge başlığını verir', function (): void {
    $text = (new PdfTextExtractor)->extract(ORNEK_PDF);
    $first = $text->pages[0][0];

    expect($text->pageCount)->toBe(2)
        ->and($text->truncated)->toBeFalse()
        ->and($first->text)->toBe('Tevekkül ve Sabır Üzerine')
        ->and($first->hasGeometry())->toBeTrue()
        ->and($first->size)->toBeGreaterThan((float) $text->pages[0][1]->size);
});

test('sayfa ve süre sınırı aşılınca kalan sayfalar atlanır ve uyarı verilir', function (): void {
    $byPages = new PdfTextExtractor(maxPages: 1)->extract(ORNEK_PDF);
    $ticks = 0.0;
    $byTime = new PdfTextExtractor(maxSeconds: 1.0, clock: function () use (&$ticks): float {
        return $ticks += 5.0;
    })->extract(ORNEK_PDF);

    expect($byPages->pages)->toHaveCount(1)
        ->and($byPages->truncated)->toBeTrue()
        ->and($byTime->pages)->toHaveCount(1)
        ->and($byTime->truncated)->toBeTrue()
        ->and((new PdfDraftBuilder)->build($byPages)->warnings)->toBe(['Belge uzun olduğu için yalnızca ilk 1 sayfa aktarıldı (2 sayfadan); kalanını elle ekleyin.']);
});

test('şifreli, metinsiz, bozuk ve çok büyük PDF Türkçe iletiyle reddedilir', function (string $file, string $reason, int $maxBytes = PdfTextExtractor::DEFAULT_MAX_BYTES): void {
    $path = match ($file) {
        'sifreli' => $this->fixtures->write('sifreli.pdf', TextPdf::make([['Gizli metin satiri burada yazili.']], encrypted: true)),
        'metinsiz' => $this->fixtures->pdf(2),
        'bos' => $this->fixtures->write('bos.pdf', ''),
        'yok' => $this->fixtures->directory().'/olmayan.pdf',
        'pdf-degil' => $this->fixtures->write('metin.pdf', 'Bu bir PDF değil.'),
        'bozuk' => $this->fixtures->write('bozuk.pdf', "%PDF-1.4\n1 0 obj << /Type /Catalog /Pages 9 0 R >> endobj\ntrailer << /Root 1 0 R >>\n%%EOF"),
        'yalnizca-ust-bilgi' => $this->fixtures->write('ust.pdf', TextPdf::make([['Aykut Tosun ornek ust bilgi satiri'], ['Aykut Tosun ornek ust bilgi satiri']])),
        default => ORNEK_PDF,
    };

    try {
        new PdfDrafter(new PdfTextExtractor(maxBytes: $maxBytes))->fromFile($path);
        $this->fail('PdfDraftFailed bekleniyordu.');
    } catch (PdfDraftFailed $exception) {
        expect($exception->reason)->toBe($reason)
            ->and($exception->getMessage())->toMatch('/PDF/u');
    }
})->with([
    'şifreli' => ['sifreli', PdfDraftFailed::ENCRYPTED],
    'metinsiz (taranmış)' => ['metinsiz', PdfDraftFailed::NO_TEXT],
    'yalnızca tekrarlanan üst bilgi' => ['yalnizca-ust-bilgi', PdfDraftFailed::NO_TEXT],
    'boş dosya' => ['bos', PdfDraftFailed::UNREADABLE],
    'olmayan dosya' => ['yok', PdfDraftFailed::UNREADABLE],
    'PDF değil' => ['pdf-degil', PdfDraftFailed::UNREADABLE],
    'bozuk yapı' => ['bozuk', PdfDraftFailed::UNREADABLE],
    'çok büyük' => ['ornek', PdfDraftFailed::TOO_LARGE, 1024],
])->group('TG-APP-09');

test('çok büyük PDF iletisi sınırı gösterir', function (): void {
    expect(PdfDraftFailed::tooLarge(20 * 1024 * 1024)->getMessage())->toContain('20 MB');
});

test('sert satır sonları birleşir; kısa çizgi yalnızca küçük harfle devam ediyorsa kalkar', function (): void {
    expect(PdfDraftBuilder::joinText('gön-', 'derildi'))->toBe('gönderildi')
        ->and(PdfDraftBuilder::joinText("ke\u{00AD}", 'lime'))->toBe('kelime')
        ->and(PdfDraftBuilder::joinText('Hz.-', 'Ali'))->toBe('Hz.- Ali')
        ->and(PdfDraftBuilder::joinText('Türk-', 'İslam'))->toBe('Türk- İslam')
        ->and(PdfDraftBuilder::joinText('', 'ilk'))->toBe('ilk')
        ->and(PdfDraftBuilder::joinText('son', ''))->toBe('son')
        ->and(PdfDraftBuilder::joinText('bir ', ' iki'))->toBe('bir iki');
})->group('TG-APP-09');

test('konumsuz metin: başlık, numaralı/büyük harfli/bilinen ara başlıklar, listeler, dipnot ve Arapça', function (): void {
    $draft = (new PdfDraftBuilder)->build(textOnly([
        [
            'Kalbin Huzuru',
            'Bu paragrafın ilk satırı oldukça uzun yazılmış bir cümleyle başlıyor ve',
            'satır sonunda bölünen bir kelimeyle de devam ediyor: gön-',
            'derildi. Kısa bir son satır.',
            '',
            'GİRİŞ',
            'İkinci paragraf tek bir satırdan oluşuyor ve burada noktayla bitiyor bu.',
            '1.2 Alt Bölüm',
            'Üçüncü paragraf burada başlar ve iki satır boyunca devam eder, sonra',
            'bir dipnot işaretiyle biter.',
            '[2]',
            ' Ardından aynı paragraf sürer.',
            'Önsöz',
            'Liste öncesi açıklama satırıdır ve bu satır da yeterince uzun tutulmuştur.',
            '• Birinci madde',
            '- İkinci madde',
            '1) Sıralı ilk',
            '2) Sıralı ikinci',
            'بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيمِ',
            '',
            '[2] Dipnot metninin ilk satırı burada yer alıyor ve uzun bir açıklama',
            'olarak devam ediyor.',
            '3',
        ],
        ['Aykut Tosun'],
    ], title: 'Microsoft Word - Kalbin Huzuru.docx'));

    expect($draft->title)->toBe('Kalbin Huzuru')
        ->and($draft->blocks)->toBe([
            ['type' => 'paragraph', 'data' => ['text' => 'Bu paragrafın ilk satırı oldukça uzun yazılmış bir cümleyle başlıyor ve satır sonunda bölünen bir kelimeyle de devam ediyor: gönderildi. Kısa bir son satır.']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'GİRİŞ']],
            ['type' => 'paragraph', 'data' => ['text' => 'İkinci paragraf tek bir satırdan oluşuyor ve burada noktayla bitiyor bu.']],
            ['type' => 'heading', 'data' => ['level' => 3, 'text' => '1.2 Alt Bölüm']],
            ['type' => 'paragraph', 'data' => ['text' => 'Üçüncü paragraf burada başlar ve iki satır boyunca devam eder, sonra bir dipnot işaretiyle biter.[2] Ardından aynı paragraf sürer.']],
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Önsöz']],
            ['type' => 'paragraph', 'data' => ['text' => 'Liste öncesi açıklama satırıdır ve bu satır da yeterince uzun tutulmuştur.']],
            ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Birinci madde', 'İkinci madde']]],
            ['type' => 'list', 'data' => ['style' => 'ordered', 'items' => ['Sıralı ilk', 'Sıralı ikinci']]],
            ['type' => 'arabic', 'data' => ['text' => 'بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّحِيمِ']],
            ['type' => 'footnote', 'data' => ['number' => 2, 'text' => 'Dipnot metninin ilk satırı burada yer alıyor ve uzun bir açıklama olarak devam ediyor.']],
            ['type' => 'paragraph', 'data' => ['text' => 'Aykut Tosun']],
        ]);
})->group('TG-APP-09');

test('sayfaların çoğunda tekrarlanan üst/alt bilgi ve sayfa numaraları atılır', function (): void {
    $page = static fn (int $number, string $body): array => ['Tefekkür Denizi · Sayı '.$number, $body, '— '.$number.' —'];

    $draft = (new PdfDraftBuilder)->build(textOnly([
        $page(1, 'Birinci sayfanın metni noktayla biten kısa bir cümledir.'),
        $page(2, 'İkinci sayfanın metni de noktayla biter.'),
        $page(3, 'Üçüncü sayfa.'),
    ]), 'dosya-adi');

    expect($draft->title)->toBe('dosya-adi')
        ->and($draft->plainText())->toBe("Birinci sayfanın metni noktayla biten kısa bir cümledir.\n\nİkinci sayfanın metni de noktayla biter.\n\nÜçüncü sayfa.");
})->group('TG-APP-09');

test('belge bilgisindeki başlık temizlenir; boşsa yedek ad, o da yoksa "Adsız taslak"', function (?string $meta, ?string $fallback, string $expected): void {
    $text = textOnly([['bu metin küçük harfle başlıyor ve başlık sayılmaz, paragraftır.']], $meta);

    expect((new PdfDraftBuilder)->build($text, $fallback)->title)->toBe($expected);
})->with([
    ['Microsoft Word - Sabır.docx', null, 'Sabır'],
    ['about:blank', 'yedek', 'yedek'],
    ['  ', '  ', PdfDraftBuilder::UNTITLED],
    [str_repeat('Uzun ', 60), null, rtrim(mb_substr(trim(str_repeat('Uzun ', 60)), 0, 249)).'…'],
]);

test('konumlu metin: punto ile H2/H3, üst simge dipnot işareti, satır aralığı ve girinti paragrafı böler', function (): void {
    $draft = (new PdfDraftBuilder)->build(new PdfText([
        positioned([
            ['Büyük Başlık', 72, 760, 24],
            ['Ana Bölüm', 72, 720, 16],
            ['Gövde metninin ilk satırı tam genişlikte yazılmış uzun bir satırdır ve', 72, 700, 11],
            ['ikinci satırda bir dipnot işaretiyle biter.', 72, 686, 11],
            ['3', 270, 690, 7],
            [' Sonra aynı satırda devam eder ve paragrafı burada bitirir.', 276, 686, 11],
            ['Yeni paragraf büyük satır aralığından sonra başlar ve yine uzun yazılmıştır,', 72, 660, 11],
            ['bitmeden devam eder.', 72, 646, 11],
            ['Girintili ilk satırla başlayan paragraf da ayrı bir paragraf olarak okunur', 90, 632, 11],
            ['ve burada biter.', 72, 618, 11],
            ['Alt Bölüm', 72, 594, 13],
            ['Madde işareti kaybolmuş birinci madde,', 100, 576, 11],
            ['ikinci satırı küçük harfle süren madde', 100, 562, 11],
            ['ve ikinci madde.', 100, 548, 11],
            ['Son paragraf gövde hizasında yazılmış tam genişlikte uzun bir satırdır.', 72, 530, 11],
            ['3 Küçük puntolu dipnot metni.', 72, 80, 8],
            ['süren dipnot satırı.', 72, 70, 8],
        ]),
        positioned([['İkinci sayfada gövde metni noktayla biter.', 72, 760, 11]], 2),
    ], 2));

    expect($draft->title)->toBe('Büyük Başlık')
        ->and($draft->blocks)->toBe([
            ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Ana Bölüm']],
            ['type' => 'paragraph', 'data' => ['text' => 'Gövde metninin ilk satırı tam genişlikte yazılmış uzun bir satırdır ve ikinci satırda bir dipnot işaretiyle biter.[3] Sonra aynı satırda devam eder ve paragrafı burada bitirir.']],
            ['type' => 'paragraph', 'data' => ['text' => 'Yeni paragraf büyük satır aralığından sonra başlar ve yine uzun yazılmıştır, bitmeden devam eder.']],
            ['type' => 'paragraph', 'data' => ['text' => 'Girintili ilk satırla başlayan paragraf da ayrı bir paragraf olarak okunur ve burada biter.']],
            ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Alt Bölüm']],
            ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Madde işareti kaybolmuş birinci madde,', 'ikinci satırı küçük harfle süren madde ve ikinci madde.']]],
            ['type' => 'paragraph', 'data' => ['text' => 'Son paragraf gövde hizasında yazılmış tam genişlikte uzun bir satırdır.']],
            ['type' => 'footnote', 'data' => ['number' => 3, 'text' => 'Küçük puntolu dipnot metni. süren dipnot satırı.']],
            ['type' => 'paragraph', 'data' => ['text' => 'İkinci sayfada gövde metni noktayla biter.']],
        ]);
})->group('TG-APP-09');

test('taslak bölümlere, düz metne ve türlere ayrılabilir', function (): void {
    $draft = new PdfDraft('Risale', [
        ['type' => 'paragraph', 'data' => ['text' => 'Takdim.']],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Birinci Bölüm']],
        ['type' => 'paragraph', 'data' => ['text' => 'Bir.']],
        ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Alt']],
        ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['a', 'b']]],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'İkinci Bölüm']],
    ]);

    expect($draft->sections())->toBe([
        ['title' => null, 'blocks' => [['type' => 'paragraph', 'data' => ['text' => 'Takdim.']]]],
        ['title' => 'Birinci Bölüm', 'blocks' => [
            ['type' => 'paragraph', 'data' => ['text' => 'Bir.']],
            ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Alt']],
            ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['a', 'b']]],
        ]],
        ['title' => 'İkinci Bölüm', 'blocks' => []],
    ])
        ->and($draft->plainText())->toBe("Takdim.\n\nBirinci Bölüm\n\nBir.\n\nAlt\n\na\nb\n\nİkinci Bölüm")
        ->and($draft->blocksOfType(BlockType::List))->toHaveCount(1)
        ->and(new PdfDraft('Boş', [])->sections())->toBe([]);
})->group('TG-APP-09');
