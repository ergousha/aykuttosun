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
 * Zaten giriş yapmış geçerli bir site üyesini giriş/kayıt/parola sıfırlama ekranlarından /hesabim'a yönlendirir (#64).
 */
final readonly class RedirectIfMemberAuthenticated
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

        if ($member instanceof Member) {
            if (! $member->canSignIn() || BlockedEmail::isBlocked($member->email) || ! $this->sessions->hasValidPasswordHash($request, $member)) {
                $this->sessions->logout($request);
            } else {
                return redirect()->route('site.uyelik.hesabim');
            }
        }

        return $next($request);
    }
}
