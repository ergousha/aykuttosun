<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Pages\PageTemplate;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Support\Pages\PageRenderer;
use Illuminate\Contracts\View\View;

/**
 * Panelden eklenen genel sayfa (/sayfa/{slug}) ve Tefekkürîlik alt sekmesi (/tefekkurilik/{slug}) (K-C7-02, K-ED-12).
 * Görünmeyen (taslak, zamanlanmış, arşiv, çöp kutusu) veya yanlış şablondaki sayfa 404; sistem sayfaları
 * sabit adreslerindedir (SystemPageController).
 */
final class PageController extends Controller
{
    public function show(PageRenderer $renderer, string $slug, string $template = PageTemplate::General->value): View
    {
        $pageTemplate = PageTemplate::from($template);
        $page = Page::ofTemplate($pageTemplate)->bySlug($slug)->visible()->with('media.variants')->first();

        abort_unless($page instanceof Page, 404);

        return $renderer->view($page);
    }
}
