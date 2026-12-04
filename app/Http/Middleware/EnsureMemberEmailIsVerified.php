<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Models\Member;
use Closure;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Tevhidhâne detay ve başvuru rotaları için doğrulanmış üye e-postası zorunluluğu (#65).
 * AuthenticateMember sonrasında çalışır; e-postası doğrulanmamış üyeyi /eposta-dogrula ekranına yönlendirir.
 */
final readonly class EnsureMemberEmailIsVerified
{
    public function __construct(private AuthFactory $auth) {}

    /**
     * @param  Closure(Request): Response  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $member = $this->auth->guard('member')->user();

        if (! $member instanceof Member) {
            return redirect()->route('site.uyelik.giris');
        }

        if (! $member->hasVerifiedEmail()) {
            return redirect()
                ->route('site.uyelik.dogrula')
                ->with('uyelik.bilgi', 'Tevhidhâne etkinliklerine erişmek için önce e-posta adresinizi doğrulayın.');
        }

        return $next($request);
    }
}
