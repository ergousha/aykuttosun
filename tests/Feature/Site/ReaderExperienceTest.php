<?php

declare(strict_types=1);

use App\Domain\Publishing\ContentStatus;
use App\Domain\Sayings\SignedQuote;
use App\Models\Article;
use Illuminate\Support\Carbon;

/*
| Okuyucu deneyimi (TG §9.3 satır 15): yazı boyutu, okuma ilerleme çubuğu, önceki/sonraki geçişi,
| paylaşım menüsü ve ses oynatıcı denetimleri.
*/

test('okuma sayfası yazı boyutu, paylaşım düğmesi ve önceki/sonraki bağlantılarını üretir', function (): void {
    $first = Article::query()->create([
        'title' => 'Birinci Yazı',
        'signed_at' => '2026-11-22',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDays(2),
        'body' => [['type' => 'paragraph', 'data' => ['text' => 'İlk yazı metni.']]],
    ]);
    $second = Article::query()->create([
        'title' => 'İkinci Yazı',
        'signed_at' => '2026-11-21',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDays(1),
        'body' => [['type' => 'paragraph', 'data' => ['text' => 'İkinci yazı metni.']]],
    ]);

    $html = (string) $this->get($first->path())->assertOk()->getContent();

    expect($html)
        ->toContain('data-test="font-smaller"')
        ->toContain('data-test="font-larger"')
        ->toContain('data-test="share"')
        ->toContain('data-share-title="Birinci Yazı"')
        ->toContain('href="'.$second->path().'" data-test="yazi-sonraki"');

    $nextHtml = (string) $this->get($second->path())->assertOk()->getContent();

    expect($nextHtml)
        ->toContain('href="'.$first->path().'" data-test="yazi-onceki"');
});

test('okuyucu betikleri yazı boyutu, ilerleme çubuğu, paylaşım menüsü ve ses sarma kurallarını içerir', function (): void {
    $readingJs = (string) file_get_contents(resource_path('js/site/reading.js'));
    $shareJs = (string) file_get_contents(resource_path('js/site/share.js'));
    $themeJs = (string) file_get_contents(resource_path('js/site/theme.js'));
    $audioJs = (string) file_get_contents(resource_path('js/moduller/sesli-dinle.js'));

    expect($readingJs)
        ->toContain("const SIZE_KEY = 'td-rs'")
        ->toContain("document.documentElement.style.setProperty('--rs', value)")
        ->toContain("bar.dataset.test = 'reading-progress'")
        ->and($shareJs)
        ->toContain('export function buildShareTargets')
        ->toContain('https://api.whatsapp.com/send?text=')
        ->toContain('https://t.me/share/url?url=')
        ->toContain('https://twitter.com/intent/tweet?text=')
        ->toContain('https://www.facebook.com/sharer/sharer.php?u=')
        ->toContain('mailto:?subject=')
        ->and($themeJs)
        ->toContain('td-theme')
        ->and($audioJs)
        ->toContain('function seek(root, seconds)')
        ->toContain('audio.pause()')
        ->and(SignedQuote::make('Niyet kalbin kıblesidir.'))
        ->toBe('“Niyet kalbin kıblesidir.” — Aykut Tosun');
})->group('TG-APP-21', 'TG-APP-11');

test('dipnotlar aşamalı iyileştirme için #dipnot-N çapalarını korur ve baloncuk betiği/stili tanımlıdır', function (): void {
    $article = Article::query()->create([
        'title' => 'Dipnotlu Yazı',
        'signed_at' => '2026-11-23',
        'status' => ContentStatus::Published,
        'published_at' => Carbon::now()->subDay(),
        'body' => [
            ['type' => 'paragraph', 'data' => ['text' => 'Birinci gönderme[1] ve ikinci gönderme[1].']],
            ['type' => 'footnote', 'data' => ['number' => 1, 'text' => '**Kaynak** ve *açıklama*.']],
        ],
    ]);

    $html = (string) $this->get($article->path())->assertOk()->getContent();
    $footnotesJs = (string) file_get_contents(resource_path('js/site/footnotes.js'));
    $extraCss = (string) file_get_contents(resource_path('css/site-extra.css'));

    expect($html)
        ->toContain('<sup class="fn-ref"><a id="dipnot-ref-1" href="#dipnot-1">1</a></sup>')
        ->toContain('<sup class="fn-ref"><a id="dipnot-ref-1-2" href="#dipnot-1">1</a></sup>')
        ->toContain('<section class="footnotes" aria-label="Dipnotlar">')
        ->toContain('<strong>Kaynak</strong> ve <em>açıklama</em>.')
        ->and($footnotesJs)
        ->toContain("popover.dataset.test = 'dipnot-baloncuk'")
        ->toContain("clone.querySelectorAll('.fn-back')")
        ->toContain("event.key === 'Escape'")
        ->and($extraCss)
        ->toContain('.fn-popover')
        ->toContain('@media print');
})->group('TG-APP-06', 'TG-APP-20', 'TG-TST-10');
