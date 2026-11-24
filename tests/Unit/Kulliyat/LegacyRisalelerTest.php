<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockRenderer;
use App\Domain\Blocks\BlockText;
use App\Domain\Blocks\RenderOptions;
use App\Domain\Blocks\TableOfContents;
use App\Domain\Blocks\TocEntry;
use App\Domain\Kulliyat\LegacyRisale;
use App\Domain\Kulliyat\LegacyRisaleler;

function legacyRisaleFile(string $name): string
{
    return (string) file_get_contents(dirname(__DIR__, 3).'/database/legacy/'.$name);
}

test('eski data.js ve risaleler.js dört risaleyi numara sırasıyla kayıpsız verir', function (): void {
    $risaleler = LegacyRisaleler::parse(legacyRisaleFile('data.js'), legacyRisaleFile('risaleler.js'));
    $source = json_decode(rtrim(trim(substr(legacyRisaleFile('risaleler.js'), (int) strpos(legacyRisaleFile('risaleler.js'), '{'))), ';'), true);

    expect(array_map(static fn (LegacyRisale $risale): array => [$risale->number, $risale->slug, $risale->title], $risaleler))->toBe([
        [1, 'insan', 'İnsan'],
        [2, 'hakiki-tevhid', 'Hakiki Tevhid'],
        [3, 'ihsan', 'İhsan'],
        [4, 'tevekkul', 'Tevekkül'],
    ]);

    foreach ($risaleler as $risale) {
        $legacy = $source[$risale->slug];
        $legacyText = implode(' ', array_map(static fn (array $block): string => preg_replace('/^•\s*/u', '', trim($block['x'])).' '.trim($block['s'] ?? ''), $legacy['blocks']));
        $legacyHeadings = array_values(array_map(static fn (array $block): string => $block['x'], array_filter($legacy['blocks'], static fn (array $block): bool => $block['t'] === 'h')));
        $legacySources = array_values(array_filter(array_map(static fn (array $block): string => trim($block['s'] ?? ''), $legacy['blocks'])));

        // Her eski bloğun metni (madde işareti hariç) ve kaynağı (râvi) yeni bloklarda vardır: kelime sayısı aynıdır.
        $plain = (string) preg_replace('/\s+/u', ' ', BlockText::plain($risale->blocks));
        $words = static fn (string $text): array => preg_split('/\s+/u', trim($text)) ?: [];

        expect($risale->subtitle)->toBe($legacy['subtitle'])
            ->and($risale->legacyBlockCount)->toBe(count($legacy['blocks']))
            ->and($risale->coverUrl)->toStartWith('https://static.wixstatic.com/')
            ->and($risale->pdfUrl)->toEndWith('.pdf')
            ->and(array_map(static fn (TocEntry $entry): string => $entry->text, TableOfContents::fromBlocks($risale->blocks)))->toBe($legacyHeadings)
            ->and(count($words($plain)))->toBe(count($words($legacyText)));

        foreach ($legacySources as $citation) {
            expect($plain)->toContain($citation);
        }
    }
})->group('TG-APP-07', 'TG-DB-12');

test('risale gövdesi eski okuyucunun işaretlemesiyle çizilir: r-h, r-q + cite, r-v, liste, r-sign', function (): void {
    $risaleler = LegacyRisaleler::parse(legacyRisaleFile('data.js'), legacyRisaleFile('risaleler.js'));
    $html = (new BlockRenderer)->render($risaleler[2]->blocks, RenderOptions::risale());

    expect($html)->toContain('<h2 id="giris" class="r-h">Giriş</h2>')
        ->toContain('<blockquote class="r-q"><p>')
        ->toContain('<cite>Buhârî, Îmân, 37; Müslim, Îmân, 1</cite></blockquote>')
        ->toContain('<ul class="r-list"><li class="r-li">Kur&apos;ân-ı Kerîm</li>')
        ->toEndWith('<p class="r-sign">Aykut TOSUN</p>')
        ->not->toContain('<script');
})->group('TG-APP-07');

test('bozuk veya eksik eski veri anlaşılır bir hatayla reddedilir', function (string $data, string $texts, string $message): void {
    expect(static fn (): array => LegacyRisaleler::parse($data, $texts))->toThrow(InvalidArgumentException::class, $message);
})->with([
    'nesne yok' => ['window.TD = 1;', '{}', 'data.js içinde nesne bulunamadı'],
    'JSON bozuk' => ['window.TD = {"risaleler": [};', '{}', 'data.js okunamadı'],
    'metin eksik' => ['window.TD = {"risaleler": [{"no": 7, "title": "X"}]};', 'window.TD_RISALE = {};', '7 numaralı risalenin metni yok'],
])->group('TG-DB-12');

test('geçersiz girdiler atlanır, başlık eksikse data.js başlığı kullanılır', function (): void {
    $risaleler = LegacyRisaleler::parse(
        'window.TD = {"risaleler": ["x", {"no": 2, "title": "İkinci", "img": "k.png", "pdf": "p.pdf"}, {"no": 1, "title": "Bir"}]};',
        'window.TD_RISALE = {"iki": {"no": 2, "blocks": [{"t": "h", "x": "Giriş"}, "x"]}, "bir": {"no": 1, "slug": "bir", "title": "Bir", "subtitle": "Alt"}, "bozuk": "x"};',
    );

    expect(array_map(static fn (LegacyRisale $risale): array => [$risale->number, $risale->slug, $risale->title, $risale->subtitle, count($risale->blocks)], $risaleler))
        ->toBe([[1, 'bir', 'Bir', 'Alt', 0], [2, 'iki', 'İkinci', '', 1]]);
})->group('TG-DB-12');
