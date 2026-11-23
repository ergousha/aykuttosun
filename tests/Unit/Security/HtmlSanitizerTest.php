<?php

declare(strict_types=1);

use App\Domain\Security\HtmlSanitizer;

beforeEach(function (): void {
    $this->sanitizer = new HtmlSanitizer;
});

test('izinli biçimleri korur', function (): void {
    $html = '<p>Bir <strong>kalın</strong>, <em>italik</em> ve <a href="https://aykuttosun.org/makaleler" title="Yazılar">bağlantı</a>.</p>'
        .'<ul><li>madde</li></ul><blockquote>alıntı</blockquote><h2>Başlık</h2><p dir="rtl" lang="ar">بسم الله</p>';

    expect($this->sanitizer->sanitize($html))->toBe($html);
})->group('TG-SEC-08');

test('betik, olay öznitelikleri, stil ve tehlikeli bağlantılar atılır', function (string $dirty, string $clean): void {
    expect($this->sanitizer->sanitize($dirty))->toBe($clean);
})->with([
    'script' => ['<p>metin</p><script>alert(1)</script>', '<p>metin</p>'],
    'onclick' => ['<p onclick="alert(1)">metin</p>', '<p>metin</p>'],
    'style' => ['<p style="color:red">metin</p>', '<p>metin</p>'],
    'javascript:' => ['<a href="javascript:alert(1)">x</a>', '<a>x</a>'],
    'data:' => ['<a href="data:text/html;base64,PHNjcmlwdD4=">x</a>', '<a>x</a>'],
    'iframe' => ['<iframe src="https://example.com"></iframe><p>a</p>', '<p>a</p>'],
    'img onerror' => ['<img src="x" onerror="alert(1)"><p>a</p>', '<p>a</p>'],
    'svg' => ['<svg><script>alert(1)</script></svg>b', 'b'],
    'kapanmamış' => ['<p><strong>kalın', '<p><strong>kalın</strong></p>'],
])->group('TG-SEC-08');

test('yeni sekmede açılan bağlantıya noopener eklenir', function (): void {
    expect($this->sanitizer->sanitize('<a href="https://example.com" target="_blank">x</a>'))
        ->toContain('rel="noreferrer noopener"');
})->group('TG-SEC-08');

test('boş girdi boş döner', function (): void {
    expect($this->sanitizer->sanitize(null))->toBe('')
        ->and($this->sanitizer->sanitize("  \n "))->toBe('');
})->group('TG-SEC-08');

test('tanım önbelleği verilen dizine yazılır', function (): void {
    $directory = sys_get_temp_dir().'/htmlpurifier-'.bin2hex(random_bytes(4));

    $sanitizer = new HtmlSanitizer($directory);

    expect($sanitizer->sanitize('<p>a</p>'))->toBe('<p>a</p>')
        ->and(is_dir($directory))->toBeTrue();
})->group('TG-SEC-08');
