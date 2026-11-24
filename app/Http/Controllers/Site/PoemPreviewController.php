<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Poem;
use Illuminate\Contracts\View\View;

/**
 * GET /onizleme/siir/{id} (TG-APP-03, K-A2-03): imzası VerifyPreviewSignature'da doğrulanan önizleme. Taslak,
 * zamanlanmış ve arşivdeki şiir de site düzeninde, noindex ile açılır; çöp kutusundaki 404.
 */
final class PoemPreviewController extends Controller
{
    public function __invoke(string $id): View
    {
        $poem = Poem::forPreview((int) $id)->first();

        abort_unless($poem instanceof Poem, 404);

        return view('site.siir.show', [
            'poem' => $poem,
            'previous' => $poem->previousVisible(),
            'next' => $poem->nextVisible(),
            'preview' => true,
        ]);
    }
}
