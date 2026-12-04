<?php

declare(strict_types=1);

namespace App\Http\Controllers\Site;

use App\Http\Controllers\Controller;
use App\Models\Member;
use App\Support\Members\MemberRegistrar;
use App\Support\Members\MemberSession;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * İmzalı e-posta doğrulama bağlantısını onaylar (#64): GET /eposta-dogrula/{id}/{hash}.
 */
final class MemberEmailVerifyController extends Controller
{
    public function __invoke(Request $request, int $id, string $hash, MemberRegistrar $registrar, MemberSession $sessions): RedirectResponse
    {
        $member = $registrar->findById($id);

        if (! $member instanceof Member || ! $registrar->verifyEmail($member, $hash)) {
            abort(403, 'E-posta doğrulama bağlantısı geçersiz.');
        }

        $current = Auth::guard('member')->user();

        if ($current instanceof Member && $current->is($member)) {
            return redirect()
                ->to($sessions->pullIntended($request))
                ->with('uyelik.basari', 'E-posta adresiniz doğrulandı.');
        }

        return redirect()
            ->route('site.uyelik.giris')
            ->with('uyelik.basari', 'E-posta adresiniz doğrulandı. Şimdi giriş yapabilirsiniz.');
    }
}
