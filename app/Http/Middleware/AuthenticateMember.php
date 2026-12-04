<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\BlockedEmail;
use App\Models\Member;
use App\Support\Members\MemberSession;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Yalnızca geçerli bir site üyesi ("member" guard) oturumunu kabul eder (#64).
 * Hesap pasifleştirilmiş, engellenmiş, e-postası engellenenler listesine alınmış, anonimleştirilmiş veya parola
 * başka bir oturumda değiştirilmişse oturumu hemen kapatır ve giriş ekranına yönlendirir.
 */
final readonly class AuthenticateMember
{
    public function __construct(
        private AuthFactory $auth,
        private MemberSession $sessions,
    ) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $member = $this->auth->guard('member')->user();

        if (! $member instanceof Member) {
            if ($request->isMethod('GET')) {
                $this->sessions->rememberIntended($request, $request->getRequestUri());
            }

            return redirect()->route('site.uyelik.giris');
        }

        if (! $member->canSignIn() || BlockedEmail::isBlocked($member->email) || ! $this->sessions->hasValidPasswordHash($request, $member)) {
            $this->sessions->logout($request);

            return redirect()
                ->route('site.uyelik.giris')
                ->with('uyelik.bilgi', 'Oturumunuz sonlandırıldı. Devam etmek için yeniden giriş yapın.');
        }

        return $next($request);
    }
}
