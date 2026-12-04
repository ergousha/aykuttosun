<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\MemberProfileUpdateRequest;
use App\Models\Member;
use App\Support\Members\MemberAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Üye profil bilgilerini güncelleme (#64): POST /hesabim/profil.
 */
final class MemberProfileController extends Controller
{
    public function update(MemberProfileUpdateRequest $request, MemberAuthenticator $authenticator): RedirectResponse
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member, 403);

        $city = trim((string) $request->string('sehir'));

        $authenticator->updateProfile(
            $member,
            trim((string) $request->string('ad_soyad')),
            $city === '' ? null : $city,
            $request->parsedPhoneE164(),
        );

        return redirect()
            ->route('site.uyelik.hesabim')
            ->with('uyelik.basari', 'Profil bilgileriniz güncellendi.');
    }
}
