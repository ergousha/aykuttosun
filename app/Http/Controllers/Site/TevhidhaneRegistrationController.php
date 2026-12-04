<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Events\RegistrationResult;
use App\Http\Controllers\Controller;
use App\Http\Requests\TevhidhaneApplyRequest;
use App\Models\Member;
use App\Support\Events\TevhidhaneRegistrar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Tevhidhâne üye başvurusu (#65): POST /etkinlikler/tevhidhane/{slug}/basvur.
 * Yalnızca giriş yapmış ve e-postasını doğrulamış üyelere açıktır (web + AuthenticateMember + verified + CSRF + StrictThrottle).
 */
final class TevhidhaneRegistrationController extends Controller
{
    public const string SUCCESS_FLASH = 'tevhidhane.basari';

    public const string NOTICE_FLASH = 'tevhidhane.bilgi';

    public function store(TevhidhaneApplyRequest $request, TevhidhaneRegistrar $registrar): RedirectResponse
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member && $member->hasVerifiedEmail(), 403);

        $event = $request->event();
        $result = $registrar->apply(
            event: $event,
            member: $member,
            city: $request->cityInput(),
            note: $request->noteInput(),
            wantsContinuation: $request->wantsContinuation(),
        );

        $redirect = $request->fromList()
            ? redirect()->route('site.etkinlikler.tevhidhane')
            : redirect()->to($event->path());

        return match ($result) {
            RegistrationResult::Received, RegistrationResult::Approved => $redirect->with(self::SUCCESS_FLASH, $result->message($event->medium)),
            RegistrationResult::Duplicate, RegistrationResult::Closed, RegistrationResult::Blocked => $redirect->with(self::NOTICE_FLASH, $result->message($event->medium)),
        };
    }
}
