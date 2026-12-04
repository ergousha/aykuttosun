<?php

declare(strict_types=1);

namespace App\Support\Members;

use App\Domain\Members\MemberRedirect;
use App\Models\BlockedEmail;
use App\Models\Member;
use Illuminate\Contracts\Auth\Factory as AuthFactory;
use Illuminate\Http\Request;
use Illuminate\Routing\Router;
use Illuminate\Support\Carbon;

/**
 * Üye oturum yönetimi: "member" auth guard oturumunu başlatır, parola özetini oturuma işler (parola değişince
 * diğer oturumları geçersiz kılmak için) ve güvenli yönlendirme adresini belirler.
 */
final readonly class MemberSession
{
    public const string PASSWORD_HASH_KEY = 'member_auth.password_hash';

    public const string MFA_PENDING_KEY = 'member_auth.mfa_pending';

    public const string INTENDED_KEY = 'member_auth.intended';

    public const int MFA_TTL_SECONDS = 600;

    public function __construct(
        private AuthFactory $auth,
        private Router $router,
    ) {}

    public function completeLogin(Request $request, Member $member, bool $remember = false): void
    {
        $request->session()->forget(self::MFA_PENDING_KEY);

        $this->auth->guard('member')->login($member, $remember);
        $request->session()->regenerate();
        $request->session()->put(self::PASSWORD_HASH_KEY, $member->getAuthPassword());

        $member->newQuery()->whereKey($member->getKey())->update(['last_login_at' => Carbon::now()]);
    }

    public function syncPasswordHash(Request $request, Member $member): void
    {
        $request->session()->put(self::PASSWORD_HASH_KEY, $member->getAuthPassword());
    }

    public function logout(Request $request): void
    {
        $this->auth->guard('member')->logout();
        $request->session()->forget([self::PASSWORD_HASH_KEY, self::MFA_PENDING_KEY, self::INTENDED_KEY]);
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }

    public function rememberIntended(Request $request, ?string $target): void
    {
        $safe = MemberRedirect::sanitize($target, '');

        if ($safe !== '') {
            $request->session()->put(self::INTENDED_KEY, $safe);
        }
    }

    public function pullIntended(Request $request): string
    {
        $fallback = $this->defaultTarget();
        $stored = $request->session()->pull(self::INTENDED_KEY);

        return MemberRedirect::sanitize(is_string($stored) ? $stored : null, $fallback);
    }

    public function defaultTarget(): string
    {
        return $this->router->has('site.etkinlikler.tevhidhane')
            ? MemberRedirect::DEFAULT_TARGET
            : MemberRedirect::FALLBACK_ACCOUNT;
    }

    public function hasValidPasswordHash(Request $request, Member $member): bool
    {
        $stored = $request->session()->get(self::PASSWORD_HASH_KEY);

        if (! is_string($stored) || $stored === '') {
            return true;
        }

        return hash_equals($member->getAuthPassword(), $stored);
    }

    public function isUsable(Request $request, Member $member): bool
    {
        return $member->canSignIn()
            && ! BlockedEmail::isBlocked($member->email)
            && $this->hasValidPasswordHash($request, $member);
    }
}
