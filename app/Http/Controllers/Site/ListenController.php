<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Content\ContentType;
use App\Http\Controllers\Controller;
use App\Support\Content\ListenCounter;
use App\Support\Statistics\HumanVisit;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /i/dinle/{tür}/{id} (plan §4.7, K-C0-03): "Sesli Dinle" oynatıcısının sayfa başına ilk oynatmada
 * gönderdiği sayaç isteği. Gövdesiz 204, no-store; bilinmeyen tür, olmayan/görünmeyen kayıt veya sesi
 * olmayan kayıt 404. Hız sınırı "dinle" (SecurityServiceProvider::RATE_LIMITS). Bot, tarayıcı otomasyonu ve önceden
 * getirme istekleri de 204 alır ama sayılmaz (okunma sayacıyla aynı süzgeç, HumanVisit; docs/kararlar.md K-DD-04).
 */
final class ListenController extends Controller
{
    public function __invoke(Request $request, ListenCounter $counter, string $tur, string $id): Response
    {
        $type = ContentType::tryFrom($tur);

        abort_unless($type instanceof ContentType && ctype_digit($id) && $counter->record($type, (int) $id, HumanVisit::is($request)), 404);

        return new Response('', 204, [
            'Cache-Control' => 'no-store, private',
            'X-Robots-Tag' => 'noindex',
        ]);
    }
}
