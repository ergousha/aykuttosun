<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Support\Content\SayingLikeCounter;
use App\Support\Statistics\HumanVisit;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * POST /i/begen/soz/{id} (docs/kararlar.md K-ED-11): söz kartı kalp beğenisini günlük toplamda sayar.
 * Gövdesiz 204, no-store, noindex; taslak/zamanlanmış/silinmiş/olmayan sözde 404. Hız sınırı "begeni"
 * (StrictThrottle). Bot ve önceden getirme istekleri 204 alır ama sayılmaz (HumanVisit).
 */
final class SayingLikeController extends Controller
{
    public function __invoke(Request $request, SayingLikeCounter $counter, string $id): Response
    {
        abort_unless(ctype_digit($id) && $counter->record((int) $id, HumanVisit::is($request)), 404);

        return new Response('', 204, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
