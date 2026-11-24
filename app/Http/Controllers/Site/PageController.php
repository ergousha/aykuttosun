<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Pages\PageTemplate;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Support\Pages\PageRenderer;
use Illuminate\Contracts\View\View;

/**
 * Sabit sayfalar (C7): biyografi (/aykut-tosun), iletişim (/iletisim), uygulama rehberi (/uygulama), genel
 * sayfalar (/sayfa/{slug}) ve imzalı önizleme (/onizleme/sayfa/{id}). Görünmeyen sayfa 404.
 */
final class PageController extends Controller
{
    public function __construct(private readonly PageRenderer $renderer) {}

    public function biography(): View
    {
        return $this->system(PageTemplate::Biography);
    }

    public function contact(): View
    {
        return $this->system(PageTemplate::Contact);
    }

    public function appGuide(): View
    {
        return $this->system(PageTemplate::AppGuide);
    }

    public function show(string $slug): View
    {
        $page = Page::ofTemplate(PageTemplate::General)->bySlug($slug)->visible()->with('media.variants')->first();

        abort_unless($page instanceof Page, 404);

        return $this->renderer->view($page);
    }

    /**
     * Panelden önizleme: durumdan bağımsız (taslak, zamanlanmış, arşiv, çöp kutusu) her sayfa, noindex.
     */
    public function preview(string $id): View
    {
        $page = Page::previewable((int) $id)->with('media.variants')->first();

        abort_unless($page instanceof Page, 404);

        return $this->renderer->view($page, preview: true);
    }

    private function system(PageTemplate $template): View
    {
        $page = Page::ofTemplate($template)->visible()->with('media.variants')->first();

        abort_unless($page instanceof Page, 404);

        return $this->renderer->view($page);
    }
}
