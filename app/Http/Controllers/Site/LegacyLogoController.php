<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;

/**
 * Eski sitenin logo adresleri (/logo/png/…, /logo/svg/…) → /brand/… (K-A1-18'de taşındı; plan §4.12). Kardeş site,
 * e-posta imzaları veya paylaşımlar logoyu eski adresiyle istiyor olabilir: kalıcı yönlendirme (301). Dosya yoksa
 * veya biçim uzantıyla uyuşmuyorsa 404.
 */
final class LegacyLogoController extends Controller
{
    public function __invoke(string $format, string $file): RedirectResponse
    {
        $path = 'brand/'.$format.'/'.$file;

        abort_unless(str_ends_with($file, '.'.$format) && is_file(public_path($path)), 404);

        return redirect('/'.$path, 301);
    }
}
