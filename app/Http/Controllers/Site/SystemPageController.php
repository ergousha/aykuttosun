<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Pages\PageTemplate;
use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Support\Pages\PageRenderer;
use Illuminate\Contracts\View\View;

/**
 * Sistem sayfaları sabit adreslerinde: biyografi (/aykut-tosun), Tefekkürîlik (/tefekkurilik), iletişim
 * (/iletisim), uygulama rehberi (/uygulama). Şablon rotanın "template" varsayılanından gelir
 * (routes/site/sayfalar.php). Görünmeyen sayfa 404.
 */
final class SystemPageController extends Controller
{
    public function __invoke(PageRenderer $renderer, string $template): View
    {
        $page = Page::ofTemplate(PageTemplate::from($template))->visible()->with('media.variants')->first();

        abort_unless($page instanceof Page, 404);

        return $renderer->view($page);
    }
}
