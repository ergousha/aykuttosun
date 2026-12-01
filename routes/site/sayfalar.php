<?php

declare(strict_types=1);

use App\Domain\Content\ContentType;
use App\Domain\Pages\PageTemplate;
use App\Http\Controllers\Site\PageController;
use App\Http\Controllers\Site\PagePreviewController;
use App\Http\Controllers\Site\SystemPageController;
use App\Http\Middleware\VerifyPreviewSignature;
use Illuminate\Support\Facades\Route;

/*
| Sabit sayfalar (C7, İG §4.8). Sistem sayfaları eski adreslerindedir (plan §4.12; sondaki eğik çizgi
| RedirectTrailingSlash ile 301); panelden eklenen genel sayfalar /sayfa/{slug} önekindedir. Önek, üst düzey
| /{slug} rotasının diğer modüllerin adreslerini gölgelemesini önler (docs/kararlar.md K-C7-02).
| Görünmeyen (taslak, zamanlanmış, arşiv, çöp kutusu) sayfa 404.
*/
Route::middleware('site')->group(static function (): void {
    foreach (PageTemplate::systemCases() as $template) {
        Route::get('/'.$template->systemSlug(), SystemPageController::class)
            ->defaults('template', $template->value)
            ->name($template->routeName());
    }

    Route::get(PageTemplate::TEFEKKURILIK_PREFIX.'{slug}', [PageController::class, 'show'])
        ->defaults('template', PageTemplate::TefekkurilikAlt->value)
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name(PageTemplate::TefekkurilikAlt->routeName());

    Route::get(PageTemplate::GENERAL_PREFIX.'{slug}', [PageController::class, 'show'])
        ->where('slug', '[a-z0-9]+(?:-[a-z0-9]+)*')
        ->name(PageTemplate::General->routeName());
});

// Önizleme (TG-APP-03, K-C0-04): her şablon, taslak ve zamanlanmış dahil. Literal önek diğer modüllerin
// /onizleme/<tür>/{id} rotalarıyla çakışmaz; VerifyPreviewSignature türü "type" parametresinden okur.
Route::middleware(['web', VerifyPreviewSignature::class])->group(static function (): void {
    Route::get('/onizleme/'.ContentType::Sayfa->value.'/{id}', PagePreviewController::class)
        ->whereNumber('id')
        ->defaults('type', ContentType::Sayfa->value)
        ->name('site.sayfa.onizleme');
});
