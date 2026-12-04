<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\MemberMfaVerifyRequest;
use App\Models\Member;
use App\Support\Members\MemberAuthenticator;
use App\Support\Members\MemberPages;
use App\Support\Members\MemberSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * İki adımlı doğrulama (TOTP / kurtarma kodu) giriş adımı (#64): GET/POST /giris/dogrulama.
 */
final class MemberMfaChallengeController extends Controller
{
    public function create(Request $request, MemberAuthenticator $authenticator, MemberPages $pages): Response|RedirectResponse
    {
        $member = $authenticator->pendingMfaMember($request);

        if (! $member instanceof Member) {
            return redirect()
                ->route('site.uyelik.giris')
                ->with('uyelik.bilgi', 'Doğrulama oturumu bulunamadı veya süresi doldu. Lütfen yeniden giriş yapın.');
        }

        return response($pages->mfaChallenge($member));
    }

    public function store(MemberMfaVerifyRequest $request, MemberAuthenticator $authenticator, MemberSession $sessions): RedirectResponse
    {
        $result = $authenticator->verifyMfa($request, (string) $request->string('kod'));

        if ($result['ok'] && $result['member'] instanceof Member) {
            $redirect = $result['member']->hasVerifiedEmail()
                ? redirect()->to($sessions->pullIntended($request))
                : redirect()->route('site.uyelik.dogrula');

            if ($result['used_recovery']) {
                return $redirect->with('uyelik.bilgi', 'Tek kullanımlık kurtarma kodu ile giriş yaptınız. Kalan kodlarınızı Hesabım sayfasından kontrol edebilirsiniz.');
            }

            return $redirect;
        }

        if (! $result['member'] instanceof Member) {
            return redirect()
                ->route('site.uyelik.giris')
                ->with('uyelik.bilgi', 'Doğrulama oturumunun süresi doldu. Lütfen yeniden giriş yapın.');
        }

        return redirect()
            ->route('site.uyelik.mfa')
            ->withErrors(['kod' => 'Doğrulama kodu geçersiz. Lütfen doğrulayıcı uygulamanızdaki güncel 6 haneli kodu veya geçerli bir kurtarma kodunu girin.']);
    }
}
