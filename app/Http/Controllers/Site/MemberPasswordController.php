<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\MemberPasswordUpdateRequest;
use App\Models\Member;
use App\Support\Members\MemberAuthenticator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * Üye parolasını güncelleme (#64): POST /hesabim/parola.
 */
final class MemberPasswordController extends Controller
{
    public function update(MemberPasswordUpdateRequest $request, MemberAuthenticator $authenticator): RedirectResponse
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member, 403);

        $authenticator->updatePassword($request, $member, (string) $request->string('parola'));

        return redirect()
            ->route('site.uyelik.hesabim')
            ->with('uyelik.basari', 'Parolanız güncellendi. Diğer açık oturumlarınız kapatıldı.');
    }
}
