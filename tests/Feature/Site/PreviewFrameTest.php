<?php

declare(strict_types=1);

use App\Domain\Publishing\PreviewUrl;
use App\Filament\Actions\PreviewAction;
use App\Http\Middleware\VerifyPreviewSignature;
use App\Support\Site\PageMeta;
use Filament\Support\Enums\Width;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Route;
use Tests\Support\Models\TestArticle;

test('Önizle eylemi kaydın imzalı önizleme adresini üretir', function (): void {
    $article = TestArticle::query()->create(['title' => 'Önizlenecek']);
    $action = PreviewAction::make()->previewType('makale');

    $url = $action->getPreviewUrl($article);
    parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $query);

    expect($url)->toStartWith(config('app.url').'/onizleme/makale/'.$article->id.'?expires=')
        ->and(app(PreviewUrl::class)->verify('makale', $article->id, $query['expires'], $query['signature']))->toBeTrue()
        ->and($action->getPreviewUrl())->toBeNull()
        ->and($action->getName())->toBe('preview')
        ->and($action->getLabel())->toBe('Önizle')
        ->and($action->getModalWidth())->toBe(Width::Screen)
        ->and($action->getExtraAttributes())->toMatchArray(['data-test' => 'preview-action']);
})->group('TG-APP-03');

test('Önizle eylemi özel adres üreticisini kullanabilir', function (): void {
    $article = TestArticle::query()->create(['title' => 'Özel']);

    $action = PreviewAction::make()->previewUrlUsing(fn (?TestArticle $record): string => '/ozel/'.$record?->id);

    expect($action->getPreviewUrl($article))->toBe('/ozel/'.$article->id);
})->group('TG-APP-03');

test('önizleme çerçevesi açık/koyu tema ve mobil/masaüstü genişlik seçimi sunar', function (): void {
    $html = view('filament.actions.preview-frame', [
        'url' => 'https://ornek.test/onizleme/makale/5?expires=1&signature=abc',
        'viewports' => PreviewAction::VIEWPORTS,
    ])->render();

    expect($html)
        ->toContain('data-test="preview-frame"')
        ->toContain('data-test="preview-iframe"')
        ->toContain('data-test="preview-theme-light"')
        ->toContain('data-test="preview-theme-dark"')
        ->toContain('data-test="preview-device-mobile"')
        ->toContain('data-test="preview-device-desktop"')
        ->toContain('data-test="preview-open-new-tab"')
        ->toContain("'tema=' + this.theme")
        ->toContain('[390,844]')
        ->toContain('[1280,800]');

    $empty = view('filament.actions.preview-frame', ['url' => null, 'viewports' => PreviewAction::VIEWPORTS])->render();
    expect($empty)->toContain('data-test="preview-unavailable"');
})->group('TG-APP-03');

test('çapalı önizleme adresinde tema sorguya eklenir, çapa sonda kalır (çerçeve koyu temayla yeniden yüklenir)', function (): void {
    $html = view('filament.actions.preview-frame', [
        'url' => 'https://ornek.test/onizleme/eser/5?expires=1&signature=abc#1-imanin-ufku',
        'viewports' => PreviewAction::VIEWPORTS,
    ])->render();

    expect($html)
        ->toContain("base: 'https:\/\/ornek.test\/onizleme\/eser\/5?expires=1\u0026signature=abc'")
        ->toContain("fragment: '#1-imanin-ufku'")
        ->toContain("'tema=' + this.theme + this.fragment");

    $plain = view('filament.actions.preview-frame', ['url' => 'https://ornek.test/onizleme/makale/5?expires=1', 'viewports' => PreviewAction::VIEWPORTS])->render();

    expect($plain)->toContain("fragment: ''");
})->group('TG-APP-03', 'TG-TST-10');

test('önizleme sayfası site düzeniyle açılır; "tema" parametresi düzende uygulanır ve saklanmaz', function (): void {
    Route::middleware(['web', VerifyPreviewSignature::class])->get(PreviewUrl::PATH_PREFIX.'/{type}/{id}', fn (): string => Blade::render(
        "@extends('site.layouts.app', ['meta' => \$meta]) @section('main')<p>Önizleme gövdesi</p>@endsection",
        ['meta' => new PageMeta(title: 'Önizleme', noindex: true)],
    ));

    // Hiçbir modülün sahiplenmediği tür: /onizleme/makale/{id} gerçek makale rotasıdır (C2).
    $url = PreviewAction::make()->previewType('test-turu')->getPreviewUrl(TestArticle::query()->create(['title' => 'X']));

    $html = (string) $this->get($url.'&tema=dark')
        ->assertOk()
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')
        ->getContent();

    expect($html)
        ->toContain('Önizleme gövdesi')
        ->toContain('<header class="topbar"')
        ->toContain('q = location.search.match(/[?&]tema=(light|dark)(?:&|$)/)')
        ->not->toContain("localStorage.setItem('td-theme'");
})->group('TG-APP-03');
