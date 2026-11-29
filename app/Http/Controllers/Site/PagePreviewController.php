<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Support\Pages\PageRenderer;
use Illuminate\Contracts\View\View;

/**
 * Panelden önizleme: GET /onizleme/sayfa/{id} (TG-APP-03, imza VerifyPreviewSignature'da). Her şablon, durumdan
 * bağımsız (taslak, zamanlanmış, arşiv, çöp kutusu); noindex.
 */
final class PagePreviewController extends Controller
{
    public function __invoke(PageRenderer $renderer, string $id): View
    {
        $page = Page::previewable((int) $id)->with('media.variants')->first();

        abort_unless($page instanceof Page, 404);

        return $renderer->view($page, preview: true);
    }
}
