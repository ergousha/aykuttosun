<?php

declare(strict_types=1);

namespace Tests\Unit\Blocks;

use App\Domain\Blocks\BlockImage;
use App\Domain\Blocks\BlockRenderer;
use App\Domain\Blocks\BlockTipTapConverter;
use App\Domain\Blocks\RenderOptions;

test('tüm blok türleri TipTap belgesine çevrilip kayıpsız geri döner', function (): void {
    $blocks = [
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Bölüm **Bir**']],
        ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Alt *Başlık*']],
        ['type' => 'paragraph', 'data' => ['text' => 'İlk **kalın**, *italik*, ***ikisi*** ve dipnot[1].']],
        ['type' => 'paragraph', 'data' => ['text' => "Birinci satır\nİkinci satır"]],
        ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Birinci **madde**', 'İkinci madde']]],
        ['type' => 'list', 'data' => ['style' => 'ordered', 'items' => ['Adım 1', 'Adım 2']]],
        ['type' => 'arabic', 'data' => ['text' => "بِسْمِ اللّٰهِ\nالرَّحْمٰنِ الرَّحِيمِ"]],
        ['type' => 'quote', 'data' => ['text' => 'İhsan, *Allah\'ı görüyormuşçasına* kulluk etmendir.', 'source' => 'Müslim, Îmân, 1']],
        ['type' => 'couplet', 'data' => ['text' => "Birinci mısra\nİkinci mısra"]],
        ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Bkz. *Buhârî*, Îmân, 37.']],
        ['type' => 'signature', 'data' => ['author' => 'Aykut Tosun', 'date' => 'İstanbul, 2026']],
        ['type' => 'image', 'data' => ['media_id' => 42, 'caption' => 'Sohbet halkası', 'alt' => 'Sohbetten bir kare']],
    ];

    $resolver = static fn (array $ids): array => [
        42 => new BlockImage(url: '/media/42.jpg', alt: 'Varsayılan alt', label: 'Sohbet', thumbnailUrl: '/media/42-720w.webp'),
    ];

    $doc = BlockTipTapConverter::toTipTap($blocks, $resolver);
    $roundTripped = BlockTipTapConverter::fromTipTap($doc);

    expect(BlockTipTapConverter::isTipTapDocument($doc))->toBeTrue()
        ->and($doc['content'][11])->toBe([
            'type' => BlockTipTapConverter::NODE_IMAGE,
            'attrs' => [
                'mediaId' => 42,
                'caption' => 'Sohbet halkası',
                'alt' => 'Sohbetten bir kare',
                'src' => '/media/42-720w.webp',
                'label' => 'Sohbet',
                'mediaAlt' => 'Varsayılan alt',
            ],
        ])
        ->and($roundTripped)->toBe($blocks)
        ->and(new BlockRenderer($resolver)->render($roundTripped, RenderOptions::risale()))
        ->toBe(new BlockRenderer($resolver)->render($blocks, RenderOptions::risale()));
})->group('TG-APP-07');

test('tamamı italik ilk paragraf alt başlık (.subtitle) olarak korunur', function (): void {
    $blocks = [
        ['type' => 'paragraph', 'data' => ['text' => '*Bu yazı bir alt başlıktır*']],
        ['type' => 'paragraph', 'data' => ['text' => 'Asıl ilk paragraf.']],
    ];

    $roundTripped = BlockTipTapConverter::fromTipTap(BlockTipTapConverter::toTipTap($blocks));
    $html = (new BlockRenderer)->render($roundTripped, RenderOptions::article());

    expect($roundTripped)->toBe($blocks)
        ->and($html)->toContain('<p class="subtitle"><em>Bu yazı bir alt başlıktır</em></p>')
        ->and($html)->toContain('<p class="dropcap">Asıl ilk paragraf.</p>');
})->group('TG-APP-07');

test('boş belge ve boş paragraflar temizlenir', function (): void {
    expect(BlockTipTapConverter::toTipTap([]))->toBe(BlockTipTapConverter::emptyDocument())
        ->and(BlockTipTapConverter::fromTipTap(BlockTipTapConverter::emptyDocument()))->toBe([])
        ->and(BlockTipTapConverter::fromTipTap([
            'type' => 'doc',
            'content' => [
                ['type' => 'paragraph'],
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => '   ']]],
                ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Dolu']]],
                ['type' => BlockTipTapConverter::NODE_QUOTE, 'content' => [
                    ['type' => BlockTipTapConverter::NODE_QUOTE_BODY],
                    ['type' => BlockTipTapConverter::NODE_QUOTE_SOURCE, 'content' => [['type' => 'text', 'text' => 'Kaynak']]],
                ]],
                ['type' => BlockTipTapConverter::NODE_FOOTNOTE, 'attrs' => ['number' => 2]],
                ['type' => BlockTipTapConverter::NODE_SIGNATURE, 'content' => [
                    ['type' => BlockTipTapConverter::NODE_SIGNATURE_AUTHOR],
                    ['type' => BlockTipTapConverter::NODE_SIGNATURE_DATE],
                ]],
            ],
        ]))->toBe([
            ['type' => 'paragraph', 'data' => ['text' => 'Dolu']],
        ]);
})->group('TG-APP-07');

test('yapıştırmadan gelen izin dışı biçim, bağlantı ve düğümler güvenle sadeleştirilir', function (): void {
    $doc = [
        'type' => 'doc',
        'content' => [
            ['type' => 'heading', 'attrs' => ['level' => 1], 'content' => [['type' => 'text', 'text' => 'Ana başlık']]],
            ['type' => 'heading', 'attrs' => ['level' => 5], 'content' => [['type' => 'text', 'text' => 'Küçük başlık']]],
            [
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'text', 'text' => 'Tıkla', 'marks' => [['type' => 'link', 'attrs' => ['href' => 'https://kotu.ornek']], ['type' => 'textColor', 'attrs' => ['color' => 'red']], ['type' => 'underline']]],
                    ['type' => 'text', 'text' => ' ve'],
                    ['type' => 'text', 'text' => ' vurgulu ', 'marks' => [['type' => 'italic']]],
                    ['type' => 'text', 'text' => 'bitiş.'],
                ],
            ],
            [
                'type' => 'blockquote',
                'content' => [
                    ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Alıntılanan metin']]],
                ],
            ],
            [
                'type' => 'codeBlock',
                'content' => [['type' => 'text', 'text' => '<script>alert(1)</script>']],
            ],
            [
                'type' => 'table',
                'content' => [
                    [
                        'type' => 'tableRow',
                        'content' => [
                            ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hücre 1']]]]],
                            ['type' => 'tableCell', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Hücre 2']]]]],
                        ],
                    ],
                ],
            ],
        ],
    ];

    $blocks = BlockTipTapConverter::fromTipTap($doc);

    expect($blocks)->toBe([
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Ana başlık']],
        ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Küçük başlık']],
        ['type' => 'paragraph', 'data' => ['text' => 'Tıkla ve *vurgulu* bitiş.']],
        ['type' => 'quote', 'data' => ['text' => 'Alıntılanan metin', 'source' => '']],
        ['type' => 'paragraph', 'data' => ['text' => '<script>alert(1)</script>']],
        ['type' => 'paragraph', 'data' => ['text' => 'Hücre 1']],
        ['type' => 'paragraph', 'data' => ['text' => 'Hücre 2']],
    ]);

    $html = (new BlockRenderer)->render($blocks);

    expect($html)->not->toContain('<a ')->not->toContain('<script>')->toContain('<em>vurgulu</em>');
})->group('TG-APP-07', 'TG-SEC-08');

test('ardışık aynı biçimli metin parçaları birleştirilir ve iç içe liste maddeleri düzleştirilir', function (): void {
    $doc = [
        'type' => 'doc',
        'content' => [
            [
                'type' => 'paragraph',
                'content' => [
                    ['type' => 'text', 'text' => 'Bi', 'marks' => [['type' => 'bold']]],
                    ['type' => 'text', 'text' => 'rleşik', 'marks' => [['type' => 'bold']]],
                ],
            ],
            [
                'type' => 'bulletList',
                'content' => [
                    [
                        'type' => 'listItem',
                        'content' => [
                            ['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Ana madde']]],
                            [
                                'type' => 'bulletList',
                                'content' => [
                                    ['type' => 'listItem', 'content' => [['type' => 'paragraph', 'content' => [['type' => 'text', 'text' => 'Alt madde']]]]],
                                ],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ];

    expect(BlockTipTapConverter::fromTipTap($doc))->toBe([
        ['type' => 'paragraph', 'data' => ['text' => '**Birleşik**']],
        ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Ana madde', 'Alt madde']]],
    ]);
})->group('TG-APP-07');

test('doğrudan blok listesi ve biyografi paragraf listesi dönüştürücüleri çalışır', function (): void {
    $direct = [
        ['type' => 'list', 'data' => ['style' => 'ordered', 'items' => [['text' => 'Bir'], ['text' => 'İki']]]],
        ['type' => 'footnote', 'data' => ['number' => 1200, 'text' => 'Üst sınır']],
        ['type' => 'signature', 'data' => ['author' => 'Aykut Tosun']],
        ['type' => 'image', 'data' => ['media_id' => 15, 'caption' => ' Altyazı ']],
        ['type' => 'image', 'data' => ['media_id' => 0, 'caption' => 'Geçersiz']],
    ];

    expect(BlockTipTapConverter::fromTipTap($direct))->toBe([
        ['type' => 'list', 'data' => ['style' => 'ordered', 'items' => ['Bir', 'İki']]],
        ['type' => 'footnote', 'data' => ['number' => 999, 'text' => 'Üst sınır']],
        ['type' => 'signature', 'data' => ['author' => 'Aykut Tosun', 'date' => '']],
        ['type' => 'image', 'data' => ['media_id' => 15, 'caption' => 'Altyazı', 'alt' => '']],
    ]);

    expect(BlockTipTapConverter::fromTipTap([
        'type' => 'doc',
        'content' => [
            ['type' => BlockTipTapConverter::NODE_IMAGE, 'attrs' => ['mediaId' => 0, 'src' => 'javascript:alert(1)']],
            ['type' => BlockTipTapConverter::NODE_IMAGE, 'attrs' => ['mediaId' => 7, 'caption' => '  Deneme  ', 'alt' => '  Alt  ', 'src' => 'https://kotu.test/x.png']],
        ],
    ]))->toBe([
        ['type' => 'image', 'data' => ['media_id' => 7, 'caption' => 'Deneme', 'alt' => 'Alt']],
    ]);

    $bioDoc = BlockTipTapConverter::paragraphsToTipTap(['Birinci paragraf.', 'İkinci paragraf.']);

    expect(BlockTipTapConverter::paragraphsFromTipTap($bioDoc))->toBe(['Birinci paragraf.', 'İkinci paragraf.'])
        ->and(BlockTipTapConverter::paragraphsFromTipTap(['p1' => ['text' => 'Eski biçim'], 'p2' => '   ']))->toBe(['Eski biçim'])
        ->and(BlockTipTapConverter::paragraphsToTipTap([]))->toBe(BlockTipTapConverter::emptyDocument())
        ->and(BlockTipTapConverter::toTipTap($bioDoc))->toBe($bioDoc)
        ->and(BlockTipTapConverter::paragraphsToTipTap($bioDoc))->toBe($bioDoc);
})->group('TG-APP-07');
