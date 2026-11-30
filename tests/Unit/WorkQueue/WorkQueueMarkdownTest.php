<?php

declare(strict_types=1);

use App\Support\WorkQueue\WorkQueueMarkdown;

test('boş veya yalnızca boşluk içeren markdown boş metin döndürür', function (): void {
    $markdown = new WorkQueueMarkdown;

    expect($markdown->toSafeHtml(null))->toBe('')
        ->and($markdown->toSafeHtml('   '))->toBe('');
})->group('TG-SEC-08');

test('markdown güvenle HTML\'e çevrilir ve bağlantılar yeni sekmede güvenli öznitelikle açılır', function (): void {
    $markdown = new WorkQueueMarkdown;
    $html = $markdown->toSafeHtml("## Özet\n\n- **Kalın** madde\n- [Doküman](https://example.com/rehber)\n\n`kod`");

    expect($html)
        ->toContain('<h2>Özet</h2>')
        ->toContain('<strong>Kalın</strong>')
        ->toContain('<code>kod</code>')
        ->toContain('href="https://example.com/rehber"')
        ->toContain('target="_blank"')
        ->toContain('rel="noopener noreferrer"');
})->group('TG-SEC-08');

test('XSS ve ham HTML temizlenir, harici görseller panel CSP\'si için bağlantıya dönüştürülür', function (): void {
    $markdown = new WorkQueueMarkdown;
    $input = <<<'MD'
<script>alert('xss')</script>
<iframe src="https://evil.test"></iframe>

[Zararlı](javascript:alert(1))

![Ekran görüntüsü](https://user-images.githubusercontent.com/1/shot.png)

![Bozuk](javascript:alert(2))
MD;

    $html = $markdown->toSafeHtml($input);

    expect($html)
        ->not->toContain('<script')
        ->not->toContain('<iframe')
        ->not->toContain('javascript:')
        ->not->toContain('<img')
        ->toContain('[Görsel: Ekran görüntüsü]')
        ->toContain('href="https://user-images.githubusercontent.com/1/shot.png"')
        ->toContain('rel="noopener noreferrer"');
})->group('TG-SEC-08', 'TG-SEC-09');
