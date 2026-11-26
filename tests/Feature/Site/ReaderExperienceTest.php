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
