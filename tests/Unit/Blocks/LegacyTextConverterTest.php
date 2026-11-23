<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockRenderer;
use App\Domain\Blocks\LegacyTextConverter;
use App\Domain\Blocks\RenderOptions;

test('eski makale gövdesi bloklara çevrilir', function (): void {
    $body = "*Alt başlık*\r\n\r\nGiriş **paragrafı**.\n\n\n## Bölüm\n\n### Alt bölüm\n\nبِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّح۪يمِ\n\n  \n\nSon.";

    expect(LegacyTextConverter::fromBody($body))->toBe([
        ['type' => 'paragraph', 'data' => ['text' => '*Alt başlık*']],
        ['type' => 'paragraph', 'data' => ['text' => 'Giriş **paragrafı**.']],
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Bölüm']],
        ['type' => 'heading', 'data' => ['level' => 3, 'text' => 'Alt bölüm']],
        ['type' => 'arabic', 'data' => ['text' => 'بِسْمِ اللّٰهِ الرَّحْمٰنِ الرَّح۪يمِ']],
        ['type' => 'paragraph', 'data' => ['text' => 'Son.']],
    ]);
})->group('TG-DB-12');

test('çevrilen gövde eski sitedeki paras() çıktısıyla aynı işaretlemeyi verir', function (): void {
    $body = "*Alt başlık*\n\nGiriş **paragrafı**.\n\n## Bölüm\n\nبِسْمِ اللّٰهِ\n\nSon.";

    expect((new BlockRenderer)->render(LegacyTextConverter::fromBody($body), RenderOptions::article()))->toBe(
        '<p class="subtitle"><em>Alt başlık</em></p>'
        .'<p class="dropcap">Giriş <strong>paragrafı</strong>.</p>'
        .'<h2 id="bolum">Bölüm</h2>'
        .'<p class="ar" dir="rtl" lang="ar">بِسْمِ اللّٰهِ</p>'
        .'<p>Son.</p>'
    );
})->group('TG-DB-12', 'TG-APP-06');

test('eski risale blokları bloklara çevrilir', function (): void {
    $blocks = LegacyTextConverter::fromRisaleBlocks([
        ['t' => 'h', 'x' => 'Giriş'],
        ['t' => 'p', 'x' => 'Paragraf.'],
        ['t' => 'p', 'x' => '• Birinci madde'],
        ['t' => 'p', 'x' => '•İkinci madde'],
        ['t' => 'q', 'x' => 'Alıntı', 's' => 'Kaynak'],
        ['t' => 'q', 'x' => 'Kaynaksız'],
        ['t' => 'v', 'x' => "Mısra 1\nMısra 2"],
        ['t' => 'p', 'x' => 'بِسْمِ اللّٰهِ'],
        ['t' => 'p', 'x' => ''],
        ['x' => 'Türsüz paragraf.'],
        ['t' => 'p', 'x' => 'Aykut Tosun'],
    ]);

    expect($blocks)->toBe([
        ['type' => 'heading', 'data' => ['level' => 2, 'text' => 'Giriş']],
        ['type' => 'paragraph', 'data' => ['text' => 'Paragraf.']],
        ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Birinci madde', 'İkinci madde']]],
        ['type' => 'quote', 'data' => ['text' => 'Alıntı', 'source' => 'Kaynak']],
        ['type' => 'quote', 'data' => ['text' => 'Kaynaksız', 'source' => '']],
        ['type' => 'couplet', 'data' => ['text' => "Mısra 1\nMısra 2"]],
        ['type' => 'arabic', 'data' => ['text' => 'بِسْمِ اللّٰهِ']],
        ['type' => 'paragraph', 'data' => ['text' => 'Türsüz paragraf.']],
        ['type' => 'signature', 'data' => ['author' => 'Aykut Tosun', 'date' => '']],
    ]);
})->group('TG-DB-12');

test('sondaki maddeler listeye eklenir ve uzun son paragraf imza sayılmaz', function (): void {
    expect(LegacyTextConverter::fromRisaleBlocks([
        ['t' => 'p', 'x' => str_repeat('uzun ', 10)],
        ['t' => 'p', 'x' => '• Son madde'],
    ]))->toBe([
        ['type' => 'paragraph', 'data' => ['text' => trim(str_repeat('uzun ', 10))]],
        ['type' => 'list', 'data' => ['style' => 'unordered', 'items' => ['Son madde']]],
    ])->and(LegacyTextConverter::fromRisaleBlocks([['t' => 'p', 'x' => str_repeat('uzun ', 10)]]))
        ->toBe([['type' => 'paragraph', 'data' => ['text' => trim(str_repeat('uzun ', 10))]]]);
})->group('TG-DB-12');

test('gerçek eski veriler hatasız çevrilir', function (): void {
    $source = (string) file_get_contents(dirname(__DIR__, 3).'/database/legacy/risaleler.js');
    $json = substr($source, (int) strpos($source, '{'));
    $risaleler = json_decode(rtrim(trim($json), ';'), true, flags: JSON_THROW_ON_ERROR);

    foreach ($risaleler as $risale) {
        $blocks = LegacyTextConverter::fromRisaleBlocks($risale['blocks']);
        $html = (new BlockRenderer)->render($blocks, RenderOptions::risale());

        expect($blocks)->not->toBeEmpty()
            ->and($html)->toContain('<h2 id="')
            ->and($html)->not->toContain('<script');
    }
})->group('TG-DB-12');
