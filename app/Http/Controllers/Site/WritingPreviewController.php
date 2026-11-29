<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Writings\WritingPages;
use Illuminate\Contracts\View\View;

/**
 * /onizleme/makale/{id}, /onizleme/deneme/{id} (TG-APP-03, K-A2-03): imza VerifyPreviewSignature'da denetlenir; tür
 * rotanın varsayılan değeridir ve son parametredir.
 */
final class WritingPreviewController extends Controller
{
    public function __invoke(WritingPages $pages, string $id, string $type): View
    {
        abort_unless(ctype_digit($id), 404);

        return $pages->preview(WritingPages::type($type), (int) $id);
    }
}
