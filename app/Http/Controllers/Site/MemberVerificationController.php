<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Support\Members\MemberPages;
use App\Support\Members\MemberRegistrar;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Üye e-posta doğrulama bekleme ekranı ve yeniden gönderim (#64):
 * GET /eposta-dogrula (show), POST /eposta-dogrula/yeniden-gonder (store).
 */
final class MemberVerificationController extends Controller
{
    public function show(MemberPages $pages): Response|RedirectResponse
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member, 403);

        if ($member->hasVerifiedEmail()) {
            return redirect()->route('site.uyelik.hesabim');
        }

        return response($pages->verifyNotice($member));
    }

    public function store(MemberRegistrar $registrar): RedirectResponse
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member, 403);

        if ($member->hasVerifiedEmail()) {
            return redirect()->route('site.uyelik.hesabim');
        }

        $registrar->resendVerification($member);

        return back()->with('uyelik.basari', 'Yeni bir doğrulama bağlantısı e-posta adresinize gönderildi.');
    }
}
