<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Events\RegistrationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\EventRegistrationRequest;
use App\Models\Event;
use App\Support\Events\EventCatalog;
use App\Support\Events\EventPages;
use App\Support\Events\VisitorRegistrar;
use App\Support\Http\Turnstile;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;

/**
 * Katılım talebi formu (İG §4.7.2, TG-APP-15; docs/kararlar.md K-D1-02, K-D1-03):
 *   GET  /etkinlik/{slug}/katilim  form ("web" grubu: oturum ve CSRF belirteci; tam sayfa önbelleğine ve service
 *                                  worker'a girmez: Cache-Control no-store)
 *   POST /etkinlik/{slug}/katilim  kayıt (CSRF zorunlu, TG-SEC-07; StrictThrottle:katilim, IP başına dakikada 5, TG-SEC-10)
 * Etkinliğin kendi sayfası (/etkinlik/{slug}) CSRF belirteci içermez ve önbellekte kalır.
 */
final class EventRegistrationController extends Controller
{
    /** Başarı sayfasına taşınan sonuç (oturum flash). */
    public const string RESULT_FLASH = 'katilim.sonuc';

    /** Formun üstünde gösterilen bilgi (ör. mükerrer başvuru). */
    public const string NOTICE_FLASH = 'katilim.bilgi';

    public function create(string $slug, EventCatalog $catalog, EventPages $pages, VisitorRegistrar $registrar, Turnstile $turnstile): Response
    {
        $event = $catalog->findVisible($slug);

        abort_unless($event instanceof Event, 404);

        return response($pages->form($event, $registrar->consentNotice(), $turnstile))
            ->header('Cache-Control', 'no-store, private');
    }

    public function store(EventRegistrationRequest $request, VisitorRegistrar $registrar): RedirectResponse
    {
        $event = $request->event();
        $result = $registrar->register($event, $request->submission(), $request->ip());
        $form = redirect()->to($event->path().'/katilim');

        return match ($result) {
            RegistrationResult::Received, RegistrationResult::Approved, RegistrationResult::Waitlisted => redirect()
                ->to($event->path().'/katilim/alindi')
                ->with(self::RESULT_FLASH, $result->value),
            RegistrationResult::Duplicate => $form->with(self::NOTICE_FLASH, $result->message($event->medium)),
            RegistrationResult::Closed => $form,
            RegistrationResult::BotCheckFailed, RegistrationResult::ConsentOutdated => $form->withInput($request->except(['onay', 'onay_surumu']))
                ->withErrors(['katilim' => $result->message($event->medium)]),
        };
    }
}
