<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Pages\PageTemplate;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Support\Pages\PageRenderer;
use Illuminate\Contracts\View\View;

/**
 * Panelden eklenen genel sayfa: /sayfa/{slug} (K-C7-02). Görünmeyen (taslak, zamanlanmış, arşiv, çöp kutusu)
 * veya sistem şablonundaki sayfa 404; sistem sayfaları eski adreslerindedir (SystemPageController).
 */
final class PageController extends Controller
{
    public function show(PageRenderer $renderer, string $slug): View
    {
        $page = Page::ofTemplate(PageTemplate::General)->bySlug($slug)->visible()->with('media.variants')->first();

        abort_unless($page instanceof Page, 404);

        return $renderer->view($page);
    }

    public function showTefekkurilikAlt(PageRenderer $renderer, string $slug): View
    {
        $page = Page::ofTemplate(PageTemplate::TefekkurilikAlt)->bySlug($slug)->visible()->with('media.variants')->first();

        abort_unless($page instanceof Page, 404);

        return $renderer->view($page);
    }
}
