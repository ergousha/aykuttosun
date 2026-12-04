<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\MemberCurrentPasswordRequest;
use App\Http\Requests\MemberMfaVerifyRequest;
use App\Models\Member;
use App\Support\Members\MemberMfaManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Üye iki adımlı doğrulama (MFA) kurulumu ve kapatma (#64):
 * POST /hesabim/mfa/baslat (store), POST /hesabim/mfa/etkinlestir (update), POST /hesabim/mfa/kapat (destroy).
 */
final class MemberMfaSetupController extends Controller
{
    public function store(Request $request, MemberMfaManager $mfa): RedirectResponse
    {
        $mfa->startSetup($request, $this->member());

        return redirect()->route('site.uyelik.hesabim')->withFragment('guvenlik-mfa');
    }

    public function update(MemberMfaVerifyRequest $request, MemberMfaManager $mfa): RedirectResponse
    {
        $codes = $mfa->confirmSetup($request, $this->member(), (string) $request->string('kod'));

        if ($codes === null) {
            return redirect()
                ->route('site.uyelik.hesabim')
                ->withFragment('guvenlik-mfa')
                ->withErrors(['kod' => 'Doğrulama kodu geçersiz. Lütfen doğrulayıcı uygulamanızdaki 6 haneli kodu kontrol edip tekrar deneyin.'], 'mfa');
        }

        return redirect()
            ->route('site.uyelik.hesabim')
            ->withFragment('guvenlik-mfa')
            ->with('uyelik.basari', 'İki adımlı doğrulama etkinleştirildi. Aşağıdaki tek kullanımlık kurtarma kodlarını güvenli bir yerde saklayın.')
            ->with(MemberMfaManager::FLASH_RECOVERY_CODES, $codes);
    }

    public function destroy(MemberCurrentPasswordRequest $request, MemberMfaManager $mfa): RedirectResponse
    {
        $mfa->disable($request, $this->member());

        return redirect()
            ->route('site.uyelik.hesabim')
            ->withFragment('guvenlik-mfa')
            ->with('uyelik.basari', 'İki adımlı doğrulama devre dışı bırakıldı.');
    }

    private function member(): Member
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member, 403);

        return $member;
    }
}
