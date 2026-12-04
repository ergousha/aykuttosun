<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Http\Requests\MemberDeleteAccountRequest;
use App\Models\Member;
use App\Support\Members\MemberAnonymizer;
use App\Support\Members\MemberMfaManager;
use App\Support\Members\MemberPages;
use App\Support\Members\MemberSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;

/**
 * Üye hesap özeti ve KVKK hesap silme (#64): GET /hesabim, POST /hesabim/sil.
 */
final class MemberAccountController extends Controller
{
    public function show(Request $request, MemberMfaManager $mfa, MemberPages $pages): Response
    {
        $member = $this->member();
        $freshCodes = $request->session()->get(MemberMfaManager::FLASH_RECOVERY_CODES);

        /** @var list<string>|null $codes */
        $codes = is_array($freshCodes) ? array_values(array_filter($freshCodes, is_string(...))) : null;

        return response($pages->account($member, $mfa->pendingSetup($request, $member), $codes));
    }

    public function destroy(MemberDeleteAccountRequest $request, MemberAnonymizer $anonymizer, MemberSession $sessions): RedirectResponse
    {
        $member = $this->member();
        $anonymizer->anonymize($member);
        $sessions->logout($request);

        return redirect()
            ->route('site.uyelik.giris')
            ->with('uyelik.basari', 'Hesabınız ve kişisel verileriniz kalıcı olarak silindi (anonimleştirildi).');
    }

    private function member(): Member
    {
        $member = Auth::guard('member')->user();
        abort_unless($member instanceof Member, 403);

        return $member;
    }
}
