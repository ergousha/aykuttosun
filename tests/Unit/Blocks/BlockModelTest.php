<?php

declare(strict_types=1);

use App\Domain\Blocks\Block;
use App\Domain\Blocks\BlockDocument;
use App\Domain\Blocks\BlockImage;
use App\Domain\Blocks\BlockMediaResolver;
use App\Domain\Blocks\BlockText;
use App\Domain\Blocks\BlockType;
use App\Domain\Blocks\FootnoteNumberer;
use App\Domain\Blocks\TableOfContents;
use App\Domain\Blocks\TocEntry;

test('blok alanları tip güvenli okunur', function (): void {
    $block = new Block(BlockType::Heading, ['level' => '3', 'text' => " Başlık \r\n", 'number' => 'x', 'items' => 'x']);

    expect($block->headingLevel())->toBe(3)
        ->and($block->text())->toBe('Başlık')
        ->and($block->text('yok'))->toBe('')
        ->and($block->int('number', 5))->toBe(5)
        ->and($block->items())->toBe([])
        ->and($block->isOrderedList())->toBeFalse()
        ->and(new Block(BlockType::Heading, ['level' => 9])->headingLevel())->toBe(2)
        ->and(new Block(BlockType::Paragraph, ['text' => ['dizi']])->text())->toBe('')
        ->and($block->toArray())->toBe(['type' => 'heading', 'data' => ['level' => '3', 'text' => " Başlık \r\n", 'number' => 'x', 'items' => 'x']]);
});

test('BlockDocument Block nesnelerini ve dizileri kabul eder', function (): void {
    $block = new Block(BlockType::Paragraph, ['text' => 'a']);

    expect(BlockDocument::parse($block))->toBe([$block])
        ->and(BlockDocument::parse([$block, ['type' => 'paragraph', 'data' => 'bozuk']]))->toBe([$block])
        ->and(BlockDocument::parse(42))->toBe([]);
});

test('blok türleri Türkçe etiketlidir', function (): void {
    expect(array_map(fn (BlockType $type): string => $type->getLabel(), BlockType::cases()))
        ->toBe(['Başlık', 'Paragraf', 'Liste', 'Arapça metin', 'Alıntı', 'Beyit', 'Dipnot', 'İmza', 'Görsel']);
});

test('içindekiler yalnızca H2 başlıklarından Türkçe slug ile kalıcı kimlik üretir', function (): void {
    $blocks = [
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Kalbin **Hâlleri**']],
        ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Alt başlık']],
        ['type' => 'paragraph', 'data' => ['text' => 'metin']],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Kalbin Hâlleri']],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => '★ ✦']],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => '  ']],
    ];

    $toc = TableOfContents::fromBlocks($blocks);

    expect(array_map(fn (TocEntry $entry): array => [$entry->id, $entry->text, $entry->blockIndex], $toc))->toBe([
        ['kalbin-halleri', 'Kalbin Hâlleri', 0],
        ['kalbin-halleri-2', 'Kalbin Hâlleri', 3],
        ['bolum', '★ ✦', 4],
    ])->and(TableOfContents::fromBlocks($blocks))->toEqual($toc);
})->group('TG-APP-06');

test('dipnot numaralayıcı ilk gönderme sırasına göre numaralar', function (): void {
    $result = FootnoteNumberer::number([
        ['type' => 'list', 'data' => ['items' => ['madde[5]']]],
        ['type' => 'quote', 'data' => ['text' => 'alıntı[2][5]']],
        ['type' => 'footnote', 'data' => ['number' => 2, 'text' => 'iki']],
        ['type' => 'footnote', 'data' => ['number' => 5, 'text' => 'beş']],
        ['type' => 'footnote', 'data' => ['number' => 5, 'text' => 'tekrar beş']],
        ['type' => 'footnote', 'data' => ['number' => 0, 'text' => 'numarasız']],
        ['type' => 'footnote', 'data' => ['number' => 9, 'text' => '']],
        ['type' => 'arabic', 'data' => ['text' => '[2]']],
    ]);

    expect($result['map'])->toBe([0 => [5 => 1, 2 => 2]])
        ->and($result['notes'])->toBe([
            ['number' => 1, 'original' => 5, 'text' => 'beş'],
            ['number' => 2, 'original' => 2, 'text' => 'iki'],
        ]);
})->group('TG-APP-06');

test('düz metin tüm blokları, gövde metni okunan blokları içerir', function (): void {
    $blocks = [
        ['type' => 'heading', 'data' => ['text' => 'Başlık']],
        ['type' => 'paragraph', 'data' => ['text' => '**Kalın** metin[1]']],
        ['type' => 'list', 'data' => ['items' => ['*bir*', 'iki']]],
        ['type' => 'quote', 'data' => ['text' => 'Alıntı', 'source' => 'Kaynak']],
        ['type' => 'couplet', 'data' => ['text' => 'Mısra']],
        ['type' => 'arabic', 'data' => ['text' => 'بسم']],
        ['type' => 'footnote', 'data' => ['number' => 1, 'text' => 'Not']],
        ['type' => 'signature', 'data' => ['author' => 'Aykut Tosun', 'date' => '2026']],
        ['type' => 'signature', 'data' => []],
        ['type' => 'image', 'data' => ['media_id' => 12, 'caption' => 'Görsel altyazısı']],
    ];

    expect(BlockText::plain($blocks))->toBe("Başlık\n\nKalın metin\n\nbir\niki\n\nAlıntı\nKaynak\n\nMısra\n\nبسم\n\nNot\n\nAykut Tosun\n2026\n\nGörsel altyazısı")
        ->and(BlockText::prose($blocks))->toBe("Kalın metin\n\nbir\niki\n\nAlıntı\n\nMısra");
});

test('BlockMediaResolver görsel kimliklerini sırasıyla ve tekrarsız toplar', function (): void {
    $blocks = [
        ['type' => 'paragraph', 'data' => ['text' => 'Metin']],
        ['type' => 'image', 'data' => ['media_id' => 7]],
        ['type' => 'image', 'data' => ['media_id' => 0]],
        ['type' => 'image', 'data' => ['media_id' => '3']],
        ['type' => 'image', 'data' => ['media_id' => 7]],
        ['type' => 'image', 'data' => ['media_id' => -2]],
    ];

    expect(BlockMediaResolver::mediaIds($blocks))->toBe([7, 3])
        ->and(BlockMediaResolver::resolve([]))->toBe([])
        ->and(new BlockImage(url: '/media/a.jpg', thumbnailUrl: '/media/a-720.webp')->previewUrl())->toBe('/media/a-720.webp')
        ->and(new BlockImage(url: '/media/a.jpg')->previewUrl())->toBe('/media/a.jpg');
})->group('TG-APP-07', 'TG-APP-19');
