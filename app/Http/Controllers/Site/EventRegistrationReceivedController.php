<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Events\RegistrationResult;
use App\Http\Controllers\Controller;
use App\Models\Event;
use App\Support\Events\EventCatalog;
use App\Support\Events\EventPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * GET /etkinlik/{slug}/katilim/alindi: "Katılım talebiniz alınmıştır" (İG §4.7.2 "Başvuru Alındı Bilgilendirmesi").
 * Sonuç bir önceki POST'un oturum flash'ındadır (yenileme formu yeniden göndermez); doğrudan açılırsa etkinlik
 * sayfasına döner. Kişisel veri göstermez; yine de önbelleğe girmez.
 */
final class EventRegistrationReceivedController extends Controller
{
    public function __invoke(Request $request, string $slug, EventCatalog $catalog, EventPages $pages): Response|RedirectResponse
    {
        $event = $catalog->findVisible($slug);

        abort_unless($event instanceof Event, 404);

        $value = $request->session()->get(EventRegistrationController::RESULT_FLASH);
        $result = RegistrationResult::tryFrom(is_string($value) ? $value : '');

        if (! $result instanceof RegistrationResult || ! $result->isSuccessful()) {
            return redirect()->to($event->path());
        }

        return response($pages->received($event, $result))->header('Cache-Control', 'no-store, private');
    }
}
