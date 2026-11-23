<?php

declare(strict_types=1);

use App\Domain\Blocks\BlockRenderer;
use App\Domain\Blocks\RenderOptions;

function block(string $type, array $data): array
{
    return ['type' => $type, 'data' => $data];
}

beforeEach(function (): void {
    $this->renderer = new BlockRenderer;
});

test('makale gövdesi eski sitenin işaretlemesini üretir', function (): void {
    $html = $this->renderer->render([
        block('paragraph', ['text' => '*Kalbin ihlâsı üzerine*']),
        block('paragraph', ['text' => 'İlk paragraf **kalın** ve *italik*.']),
        block('heading', ['level' => 2, 'text' => 'İhlâs Nedir?']),
        block('paragraph', ['text' => 'İkinci paragraf.']),
        block('heading', ['level' => 3, 'text' => 'Alt başlık']),
    ], RenderOptions::article());

    expect($html)->toBe(
        '<p class="subtitle"><em>Kalbin ihlâsı üzerine</em></p>'
        .'<p class="dropcap">İlk paragraf <strong>kalın</strong> ve <em>italik</em>.</p>'
        .'<h2 id="ihlas-nedir">İhlâs Nedir?</h2>'
        .'<p>İkinci paragraf.</p>'
        .'<h3>Alt başlık</h3>'
    );
})->group('TG-APP-06');

test('dropcap yalnızca ilk normal paragrafa ve yalnızca istenince eklenir', function (): void {
    $blocks = [
        block('heading', ['text' => 'Giriş']),
        block('arabic', ['text' => 'بسم الله']),
        block('paragraph', ['text' => 'Bir.']),
        block('paragraph', ['text' => 'İki.']),
    ];

    expect($this->renderer->render($blocks, RenderOptions::article()))
        ->toContain('<p class="dropcap">Bir.</p><p>İki.</p>')
        ->and($this->renderer->render($blocks))->not->toContain('dropcap');
})->group('TG-APP-06');

test('Arapça blok sağdan sola ve Arapça dil etiketiyle çizilir', function (): void {
    expect($this->renderer->render([block('arabic', ['text' => "بِسْمِ اللّٰهِ\nالرَّحْمٰنِ <b>"])]))
        ->toBe('<p class="ar" dir="rtl" lang="ar">بِسْمِ اللّٰهِ<br>الرَّحْمٰنِ &lt;b&gt;</p>');
})->group('TG-APP-06');

test('alıntı, beyit ve imza risale stillerini kullanır', function (): void {
    $html = $this->renderer->render([
        block('quote', ['text' => 'Nefsini bilen Rabbini bilir.', 'source' => 'Hadis-i Şerif']),
        block('quote', ['text' => 'Kaynaksız alıntı.']),
        block('couplet', ['text' => "Birinci mısra,\nİkinci mısra."]),
        block('signature', ['author' => 'Aykut Tosun', 'date' => 'Ramazan 1447']),
        block('signature', ['author' => 'Aykut Tosun']),
    ]);

    expect($html)->toBe(
        '<blockquote class="r-q"><p>Nefsini bilen Rabbini bilir.</p><cite>Hadis-i Şerif</cite></blockquote>'
        .'<blockquote class="r-q"><p>Kaynaksız alıntı.</p></blockquote>'
        ."<p class=\"r-v\">Birinci mısra,\nİkinci mısra.</p>"
        .'<p class="r-sign">Aykut Tosun<br><span class="r-sign-date">Ramazan 1447</span></p>'
        .'<p class="r-sign">Aykut Tosun</p>'
    );
})->group('TG-APP-06');

test('listeler madde işaretli veya numaralı çizilir', function (): void {
    expect($this->renderer->render([block('list', ['style' => 'unordered', 'items' => ['Bir', ['text' => '**İki**'], '', null]])]))
        ->toBe('<ul class="r-list"><li class="r-li">Bir</li><li class="r-li"><strong>İki</strong></li></ul>')
        ->and($this->renderer->render([block('list', ['style' => 'ordered', 'items' => ['Bir', 'İki']])]))
        ->toBe('<ol class="r-list r-list-ol"><li>Bir</li><li>İki</li></ol>')
        ->and($this->renderer->render([block('list', ['items' => []])]))->toBe('');
})->group('TG-APP-06');

test('risale başlıkları r-h sınıfı ve kalıcı çapa kimliği alır', function (): void {
    expect($this->renderer->render([
        block('heading', ['text' => 'Giriş']),
        block('heading', ['text' => 'Giriş']),
    ], RenderOptions::risale()))->toBe('<h2 id="giris" class="r-h">Giriş</h2><h2 id="giris-2" class="r-h">Giriş</h2>');
})->group('TG-APP-06');

test('kullanıcı metnindeki HTML her blokta kaçışlanır', function (string $type, array $data): void {
    $html = $this->renderer->render([block($type, $data)]);

    expect($html)->not->toContain('<script')
        ->and($html)->not->toContain('<img')
        ->and($html)->toContain('&lt;');
})->with([
    'paragraf' => ['paragraph', ['text' => '<script>alert(1)</script>']],
    'başlık' => ['heading', ['text' => '<img src=x onerror=alert(1)>']],
    'liste' => ['list', ['items' => ['<script>x</script>']]],
    'Arapça' => ['arabic', ['text' => '<script>x</script>']],
    'alıntı' => ['quote', ['text' => '<script>', 'source' => '<img src=x>']],
    'beyit' => ['couplet', ['text' => '<script>']],
    'imza' => ['signature', ['author' => '<script>', 'date' => '<img>']],
])->group('TG-SEC-08', 'TG-APP-06');

test('kalın/italik işaretleri öznitelik enjeksiyonuna yol açmaz', function (): void {
    expect($this->renderer->render([block('paragraph', ['text' => '**"onmouseover=alert(1) x="**'])]))
        ->toBe('<p><strong>&quot;onmouseover=alert(1) x=&quot;</strong></p>');
})->group('TG-SEC-08');

test('paragraf içindeki satır sonu korunur', function (): void {
    expect($this->renderer->render([block('paragraph', ['text' => "Bir satır\r\nİkinci satır"])]))
        ->toBe('<p>Bir satır<br>İkinci satır</p>');
})->group('TG-APP-06');

test('dipnotlar gönderme sırasıyla numaralanır ve sona eklenir', function (): void {
    $html = $this->renderer->render([
        block('paragraph', ['text' => 'Önce ikinci not[7], sonra birinci[3], tekrar[7] ve olmayan[9].']),
        block('footnote', ['number' => 3, 'text' => 'Birinci not *kaynak*.']),
        block('footnote', ['number' => 7, 'text' => 'İkinci not.']),
        block('footnote', ['number' => 8, 'text' => 'Gönderilmeyen not.']),
    ]);

    expect($html)->toBe(
        '<p>Önce ikinci not<sup class="fn-ref"><a id="dipnot-ref-1" href="#dipnot-1">1</a></sup>, '
        .'sonra birinci<sup class="fn-ref"><a id="dipnot-ref-2" href="#dipnot-2">2</a></sup>, '
        .'tekrar<sup class="fn-ref"><a id="dipnot-ref-1-2" href="#dipnot-1">1</a></sup> ve olmayan[9].</p>'
        .'<section class="footnotes" aria-label="Dipnotlar"><ol>'
        .'<li id="dipnot-1">İkinci not. <a class="fn-back" href="#dipnot-ref-1" aria-label="Metne dön">↩</a></li>'
        .'<li id="dipnot-2">Birinci not <em>kaynak</em>. <a class="fn-back" href="#dipnot-ref-2" aria-label="Metne dön">↩</a></li>'
        .'<li id="dipnot-3">Gönderilmeyen not.</li>'
        .'</ol></section>'
    );
})->group('TG-APP-06');

test('dipnot gibi adlandırılan başlıklar dipnot kimlikleriyle çakışmaz', function (): void {
    $html = $this->renderer->render([
        block('heading', ['level' => 2, 'text' => 'Dipnot 1']),
        block('heading', ['level' => 2, 'text' => 'Dipnot']),
        block('heading', ['level' => 2, 'text' => 'Dipnot']),
        block('heading', ['level' => 2, 'text' => 'Dipnot ref 1']),
        block('paragraph', ['text' => 'Metin[1][2].']),
        block('footnote', ['number' => 1, 'text' => 'Bir.']),
        block('footnote', ['number' => 2, 'text' => 'İki.']),
    ]);

    preg_match_all('/\sid="([^"]+)"/', $html, $ids);

    expect($ids[1])->toBe([
        'bolum-dipnot-1', 'bolum-dipnot', 'bolum-dipnot-2', 'bolum-dipnot-ref-1',
        'dipnot-ref-1', 'dipnot-ref-2', 'dipnot-1', 'dipnot-2',
    ])->and(array_unique($ids[1]))->toHaveCount(8);
})->group('TG-APP-06');

test('JSON dizgisi, Builder UUID anahtarları ve bozuk veri kabul edilir', function (): void {
    $json = json_encode([block('paragraph', ['text' => 'JSON'])]);

    expect($this->renderer->render($json))->toBe('<p>JSON</p>')
        ->and($this->renderer->render(['9f1c-uuid' => block('paragraph', ['text' => 'UUID'])]))->toBe('<p>UUID</p>')
        ->and($this->renderer->render('{bozuk'))->toBe('')
        ->and($this->renderer->render(null))->toBe('')
        ->and($this->renderer->render([['type' => 'video', 'data' => []], ['data' => []], 'x', block('paragraph', ['text' => ''])]))->toBe('')
        ->and($this->renderer->render([block('heading', ['text' => ''])]))->toBe('')
        ->and($this->renderer->render([block('arabic', ['text' => '']), block('quote', ['text' => '']), block('couplet', ['text' => '']), block('signature', [])]))->toBe('');
})->group('TG-APP-06');
