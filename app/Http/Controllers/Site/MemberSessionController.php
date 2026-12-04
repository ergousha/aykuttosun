<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Domain\Members\MemberRedirect;
use App\Http\Controllers\Controller;
use App\Http\Requests\MemberLoginRequest;
use App\Models\Member;
use App\Support\Members\MemberAuthenticator;
use App\Support\Members\MemberPages;
use App\Support\Members\MemberSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Üye giriş ve çıkış işlemleri (#64): GET/POST /giris, POST /cikis.
 */
final class MemberSessionController extends Controller
{
    public function create(Request $request, MemberPages $pages, MemberSession $sessions): Response
    {
        $hedef = $request->input('hedef');
        $intended = is_string($hedef) ? MemberRedirect::sanitize($hedef, '') : '';

        if ($intended !== '') {
            $sessions->rememberIntended($request, $intended);
        }

        return response($pages->login($intended !== '' ? $intended : null));
    }

    public function store(MemberLoginRequest $request, MemberAuthenticator $authenticator, MemberSession $sessions): RedirectResponse
    {
        $hedef = $request->input('hedef');

        if (is_string($hedef) && $hedef !== '') {
            $sessions->rememberIntended($request, $hedef);
        }

        $result = $authenticator->attempt(
            $request,
            (string) $request->string('eposta'),
            (string) $request->string('parola'),
            $request->boolean('hatirla'),
        );

        if ($result['outcome'] === MemberAuthenticator::OUTCOME_MFA_REQUIRED) {
            return redirect()->route('site.uyelik.mfa');
        }

        if ($result['outcome'] === MemberAuthenticator::OUTCOME_AUTHENTICATED && $result['member'] instanceof Member) {
            if (! $result['member']->hasVerifiedEmail()) {
                return redirect()->route('site.uyelik.dogrula');
            }

            return redirect()->to($sessions->pullIntended($request));
        }

        return redirect()
            ->route('site.uyelik.giris')
            ->withInput($request->only(['eposta', 'hatirla', 'hedef']))
            ->withErrors(['eposta' => $result['error'] ?? __('auth.failed')]);
    }

    public function destroy(Request $request, MemberSession $sessions): RedirectResponse
    {
        $sessions->logout($request);

        return redirect()
            ->route('site.uyelik.giris')
            ->with('uyelik.bilgi', 'Oturumunuz kapatıldı.');
    }
}
