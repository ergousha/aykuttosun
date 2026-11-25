<?php

declare(strict_types=1);

use App\Domain\Blocks\LegacyTextConverter;
use App\Domain\Kulliyat\LegacyRisaleler;
use App\Domain\Legacy\FormatProfile;
use App\Domain\Legacy\FormatProfiles;
use App\Domain\Poetry\LegacyPoemConverter;
use Tests\Support\Legacy\LegacyFixture;

/*
| Biçim denetimi (TG-DB-12, İG §8 "biçim kaybı olmadan"): eski kaynağın ve dönüştürülmüş kaydın biçim özetleri ayrı
| ayrı çıkarılır; gerçek eski verinin her öğesinde eşittir ve her türlü kayıp fark olarak raporlanır.
*/

test('her makale ve denemede eski gövde ile dönüştürülmüş bloklar aynı biçimdedir', function (): void {
    $dataset = LegacyFixture::dataset();
    $checked = 0;
    $footnotes = 0;
    $arabic = 0;

    foreach ([...$dataset->items('makaleler'), ...$dataset->items('denemeler')] as $item) {
        $legacy = FormatProfiles::fromLegacyBody($item['body']);
        $target = FormatProfiles::fromBlocks(LegacyTextConverter::fromBody($item['body']));

        expect($legacy->differences($target))->toBe([], $item['slug'])
            ->and($legacy)->toEqual($target);

        $footnotes += $legacy->counts['dipnot'];
        $arabic += $legacy->counts['arapca'];
        $checked++;
    }

    expect($checked)->toBe(16)->and($footnotes)->toBe(14)->and($arabic)->toBeGreaterThan(0);
})->group('TG-DB-12');

test('her risalede risaleler.js blokları ile dönüştürülmüş bloklar aynı biçimdedir', function (): void {
    $dataset = LegacyFixture::dataset();
    $texts = $dataset->risaleTexts();

    foreach (LegacyRisaleler::parse($dataset->dataJs(), $dataset->risalelerJs()) as $risale) {
        $legacy = FormatProfiles::fromRisaleBlocks($texts[$risale->slug]['blocks']);
        $target = FormatProfiles::fromBlocks($risale->blocks, withSections: true);

        expect($legacy->differences($target))->toBe([], $risale->slug)
            ->and($legacy->counts['baslik2'])->toBe(10)
            ->and($legacy->counts['liste'])->toBeGreaterThan(20)
            ->and($legacy->counts['kelime'])->toBeGreaterThan(3000);
    }
})->group('TG-DB-12');

test('her şiirde eski gövde ile şiir + imza aynı kıta ve mısra sayısındadır', function (): void {
    $dataset = LegacyFixture::dataset();
    $bodies = array_column($dataset->items('siirler'), 'body', 'slug');

    foreach (LegacyPoemConverter::fromDataJs($dataset->dataJs()) as $poem) {
        $legacy = FormatProfiles::fromLegacyPoem($bodies[$poem->slug]);

        expect($legacy->differences(FormatProfiles::fromPoem($poem->body, $poem->signature)))->toBe([], $poem->slug)
            ->and($legacy->counts['misra'])->toBeGreaterThan(0);
    }
})->group('TG-DB-12');

test('kayıp başlık, alıntı kaynağı, liste, mısra ve metin değişikliği fark olarak yazılır', function (): void {
    $body = "## Giriş\n\nİlk paragraf [1].\n\n### Ara\n\nبِسْمِ اللَّهِ الرَّحْمَٰنِ الرَّحِيمِ\n\n[1] Kaynak.";
    $legacy = FormatProfiles::fromLegacyBody($body);
    $blocks = LegacyTextConverter::fromBody($body);
    array_shift($blocks);
    $blocks[0]['data']['text'] = 'İlk paragraf.';

    expect($legacy->counts)->toBe(['baslik2' => 1, 'baslik3' => 1, 'paragraf' => 2, 'arapca' => 1, 'dipnot' => 2, 'kelime' => 11])
        ->and($legacy->differences(FormatProfiles::fromBlocks($blocks)))->toBe([
            'bölüm başlığı (H2): kaynakta 1, hedefte 0',
            'dipnot göndermesi: kaynakta 2, hedefte 1',
            'kelime: kaynakta 11, hedefte 9',
            'metin aynı değil',
        ])
        ->and($legacy->summary())->toBe('1 bölüm başlığı (H2), 1 ara başlık (H3), 2 paragraf, 1 Arapça paragraf, 2 dipnot göndermesi, 11 kelime');

    $risale = [['t' => 'h', 'x' => 'Bölüm'], ['t' => 'q', 'x' => 'Alıntı', 's' => 'Kaynak'], ['t' => 'v', 'x' => "Mısra\nMısra"], ['t' => 'p', 'x' => '• madde'], ['t' => 'p', 'x' => ''], ['x' => 'Son']];
    $converted = LegacyTextConverter::fromRisaleBlocks($risale);
    $converted[1]['data']['source'] = '';

    expect(FormatProfiles::fromRisaleBlocks($risale)->differences(FormatProfiles::fromBlocks($converted, withSections: true)))
        ->toBe(['alıntı kaynağı: kaynakta 1, hedefte 0', 'kelime: kaynakta 7, hedefte 6', 'metin aynı değil'])
        ->and(FormatProfiles::fromLegacyPoem("a\nb\n\nc")->differences(FormatProfiles::fromPoem("a\nb", null)))
        ->toBe(['kıta: kaynakta 2, hedefte 1', 'mısra: kaynakta 3, hedefte 2', 'kelime: kaynakta 3, hedefte 2', 'metin aynı değil']);
})->group('TG-DB-12');

test('dipnot bloğu ve imza paragraf sayılır; boşluk farkı metin farkı değildir', function (): void {
    $blocks = [
        ['type' => 'paragraph', 'data' => ['text' => "Bir\u{00A0}paragraf  [1]"]],
        ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Not']],
        ['type' => 'signature', 'data' => ['author' => 'Aykut TOSUN', 'date' => '']],
        ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Ara']],
        ['type' => 'quote', 'data' => ['text' => 'Söz', 'source' => '']],
        ['type' => 'couplet', 'data' => ['text' => 'Mısra']],
        ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['a', 'b']]],
    ];
    $profile = FormatProfiles::fromBlocks($blocks);

    expect($profile->counts)->toMatchArray(['paragraf' => 3, 'dipnot' => 2, 'baslik3' => 1, 'alinti' => 1, 'beyit' => 1, 'liste' => 2])
        ->and(FormatProfile::normalize(" a\u{00A0}\n b\u{200B} "))->toBe('a b')
        ->and(FormatProfile::make([], [''])->counts['kelime'])->toBe(0);
})->group('TG-DB-12');
