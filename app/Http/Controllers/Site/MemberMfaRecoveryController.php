<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\MemberCurrentPasswordRequest;
use App\Models\Member;
use App\Support\Members\MemberMfaManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;

/**
 * MFA kurtarma kodlarını yenileme (#64): POST /hesabim/mfa/kurtarma-kodlari.
 */
final class MemberMfaRecoveryController extends Controller
{
    public function store(MemberCurrentPasswordRequest $request, MemberMfaManager $mfa): RedirectResponse
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member, 403);

        if (! $member->hasMfaEnabled()) {
            return redirect()->route('site.uyelik.hesabim')->withFragment('guvenlik-mfa');
        }

        $codes = $mfa->regenerateRecoveryCodes($member);

        return redirect()
            ->route('site.uyelik.hesabim')
            ->withFragment('guvenlik-mfa')
            ->with('uyelik.basari', 'Kurtarma kodlarınız yenilendi. Eski kodlar artık geçersizdir.')
            ->with(MemberMfaManager::FLASH_RECOVERY_CODES, $codes);
    }
}
