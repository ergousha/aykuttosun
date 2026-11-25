<?php

declare(strict_types=1);

use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyMediaCatalog;
use App\Domain\Media\MediaType;
use Tests\Support\Legacy\LegacyFixture;

/*
| Eski sitenin medyası (İG §8: kapak/PDF'ler, portre, kurumsal logolar): uzak adresler ve depodaki logolar.
*/

test('gerçek veride portre, eski logo, dört kapak, dört risale PDF\'i ve makale PDF\'i', function (): void {
    $catalog = LegacyMediaCatalog::fromDataset(LegacyFixture::dataset(), ['public/brand/png/aykut-tosun-yatay-beyaz.png', 'public/icons/tefekkur-denizi-simge.png', 'public/brand/png/aykut-tosun-yatay-beyaz.png']);

    expect(array_keys($catalog))->toBe([
        'portre', 'eski-logo',
        'risale:1:kapak', 'risale:1:pdf', 'risale:2:kapak', 'risale:2:pdf', 'risale:3:kapak', 'risale:3:pdf', 'risale:4:kapak', 'risale:4:pdf',
        'makale:allahin-rahmetinden-umit-kesilir-mi:pdf',
        'logo:aykut-tosun-yatay-beyaz.png', 'logo:tefekkur-denizi-simge.png',
    ]);

    $cover = $catalog['risale:1:kapak'];
    $pdf = $catalog['risale:3:pdf'];
    $logo = $catalog['logo:aykut-tosun-yatay-beyaz.png'];

    expect($cover->type)->toBe(MediaType::Image)
        ->and($cover->fileName)->toBe('risale-1-kapak.png')
        ->and($cover->originalName)->toBe('insan.png')
        ->and($cover->title)->toBe('İnsan – risale kapağı')
        ->and($cover->alt)->toBe('İnsan risalesinin kapağı')
        ->and($cover->isRemote())->toBeTrue()
        ->and($cover->host())->toBe('static.wixstatic.com')
        ->and($cover->source())->toStartWith('https://static.wixstatic.com/')
        ->and($pdf->type)->toBe(MediaType::Pdf)
        ->and($pdf->fileName)->toBe('risale-3-pdf.pdf')
        ->and($pdf->title)->toBe('İhsan – İrfan Risaleleri 3 (PDF)')
        ->and($pdf->host())->toBe('www.tefekkurdenizi.com')
        ->and($catalog['portre']->fileName)->toBe('portre.jpeg')
        ->and($catalog['makale:allahin-rahmetinden-umit-kesilir-mi:pdf']->fileName)->toBe('makale-allahin-rahmetinden-umit-kesilir-mi-pdf.pdf')
        ->and($logo->isRemote())->toBeFalse()
        ->and($logo->host())->toBeNull()
        ->and($logo->source())->toBe('depo:public/brand/png/aykut-tosun-yatay-beyaz.png')
        ->and($logo->title)->toBe('Aykut Tosun logosu – yatay, beyaz')
        ->and($logo->alt)->toBe('Aykut Tosun logosu');
})->group('TG-DB-12');

test('logo adları', function (string $file, string $title): void {
    expect(LegacyMediaCatalog::brandTitle($file))->toBe($title);
})->with([
    ['aykut-tosun-ikon-altin-krem.png', 'Aykut Tosun logosu – ikon, altın krem'],
    ['aykut-tosun-kare-lacivert-zemin.png', 'Aykut Tosun logosu – kare, lacivert zemin'],
    ['aykut-tosun-ikon-uygulama.png', 'Aykut Tosun logosu – ikon, uygulama simgesi'],
    ['tefekkur-denizi-yatay.png', 'Tefekkür Denizi İrfan Okulu logosu – yatay'],
    ['aykut-tosun.png', 'Aykut Tosun logosu'],
    ['aykut-tosun-ozel-renk.png', 'Aykut Tosun logosu – ozel renk'],
]);

test('adresi olmayan, numarasız veya uzantısız öğeler', function (): void {
    $dataset = new LegacyDataset([
        'site' => ['portrait' => 'https://ornek.test/', 'logo' => ''],
        'risaleler' => [['title' => 'Numarasız', 'img' => 'https://ornek.test/a.png'], ['no' => 7, 'title' => 'Yedi', 'img' => '', 'pdf' => 'https://ornek.test/belge']],
        'denemeler' => [['slug' => 'd', 'title' => 'D', 'pdf' => 'https://ornek.test/d.pdf'], ['slug' => '', 'pdf' => 'https://ornek.test/x.pdf']],
    ], []);
    $catalog = LegacyMediaCatalog::fromDataset($dataset);

    expect(array_keys($catalog))->toBe(['portre', 'risale:7:pdf', 'deneme:d:pdf'])
        ->and($catalog['portre']->fileName)->toBe('portre.jpg')
        ->and($catalog['portre']->originalName)->toBe('portre.jpg')
        ->and($catalog['risale:7:pdf']->fileName)->toBe('risale-7-pdf.pdf');
})->group('TG-DB-12');
