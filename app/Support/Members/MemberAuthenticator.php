<?php

declare(strict_types=1);

namespace App\Support\Members;

use App\Domain\Members\MemberEmail;
use App\Domain\Members\RecoveryCodes;
use App\Domain\Members\Totp;
use App\Domain\Security\LockoutSchedule;
use App\Models\BlockedEmail;
use App\Models\Member;
use App\Support\Auth\LoginThrottle;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * Üye girişi, MFA adımı ve parola sıfırlama servisi (#64).
 * Panel kullanıcılarından tamamen yalıtılmıştır: LoginThrottle'ı "member" alanında, parola sıfırlamayı
 * "members" aracısında (member_password_reset_tokens) kullanır.
 */
final readonly class MemberAuthenticator
{
    public const string OUTCOME_AUTHENTICATED = 'authenticated';

    public const string OUTCOME_MFA_REQUIRED = 'mfa_required';

    public const string OUTCOME_LOCKED = 'locked';

    public const string OUTCOME_FAILED = 'failed';

    public function __construct(
        private LoginThrottle $throttle,
        private MemberSession $sessions,
    ) {}

    /**
     * @return array{outcome: string, member: ?Member, error: ?string}
     */
    public function attempt(Request $request, string $email, string $password, bool $remember = false): array
    {
        $normalizedEmail = MemberEmail::tryParse($email)?->value() ?? mb_strtolower(trim($email));
        $reservation = $this->throttle->reserve($normalizedEmail, $request->ip(), LoginThrottle::REALM_MEMBER);

        if ($reservation->isRejected()) {
            return [
                'outcome' => self::OUTCOME_LOCKED,
                'member' => null,
                'error' => __('auth.lockout', ['minutes' => LockoutSchedule::remainingMinutes($reservation->lockedFor)]),
            ];
        }

        $member = $normalizedEmail !== '' ? Member::query()->where('email', $normalizedEmail)->first() : null;
        $valid = $member instanceof Member
            && $member->canSignIn()
            && ! BlockedEmail::isBlocked($member->email)
            && Hash::check($password, $member->password);

        if (! $valid) {
            $error = $reservation->lockoutSeconds > 0
                ? __('auth.lockout', ['minutes' => LockoutSchedule::remainingMinutes($reservation->lockoutSeconds)])
                : __('auth.failed');

            return [
                'outcome' => $reservation->lockoutSeconds > 0 ? self::OUTCOME_LOCKED : self::OUTCOME_FAILED,
                'member' => null,
                'error' => $error,
            ];
        }

        $this->throttle->release($reservation);
        $this->throttle->clear($member);

        if ($member->hasMfaEnabled()) {
            $request->session()->put(MemberSession::MFA_PENDING_KEY, [
                'member_id' => $member->id,
                'remember' => $remember,
                'expires_at' => Carbon::now()->addSeconds(MemberSession::MFA_TTL_SECONDS)->getTimestamp(),
            ]);

            return [
                'outcome' => self::OUTCOME_MFA_REQUIRED,
                'member' => $member,
                'error' => null,
            ];
        }

        $this->sessions->completeLogin($request, $member, $remember);

        return [
            'outcome' => self::OUTCOME_AUTHENTICATED,
            'member' => $member,
            'error' => null,
        ];
    }

    public function pendingMfaMember(Request $request): ?Member
    {
        $pending = $request->session()->get(MemberSession::MFA_PENDING_KEY);

        if (! is_array($pending)) {
            return null;
        }

        $memberId = $pending['member_id'] ?? null;
        $expiresAt = $pending['expires_at'] ?? null;

        if (! is_int($memberId) || ! is_int($expiresAt) || Carbon::now()->getTimestamp() > $expiresAt) {
            $request->session()->forget(MemberSession::MFA_PENDING_KEY);

            return null;
        }

        $member = Member::query()->find($memberId);

        if (! $member instanceof Member || ! $member->canSignIn() || BlockedEmail::isBlocked($member->email) || ! $member->hasMfaEnabled()) {
            $request->session()->forget(MemberSession::MFA_PENDING_KEY);

            return null;
        }

        return $member;
    }

    /**
     * @return array{ok: bool, member: ?Member, used_recovery: bool}
     */
    public function verifyMfa(Request $request, string $code): array
    {
        $pending = $request->session()->get(MemberSession::MFA_PENDING_KEY);
        $member = $this->pendingMfaMember($request);

        if (! $member instanceof Member || ! is_array($pending)) {
            return ['ok' => false, 'member' => null, 'used_recovery' => false];
        }

        $secret = $member->mfa_secret;
        $remember = ($pending['remember'] ?? false) === true;

        if (is_string($secret) && Totp::verify($secret, $code, Carbon::now()->getTimestamp())) {
            $this->sessions->completeLogin($request, $member, $remember);

            return ['ok' => true, 'member' => $member, 'used_recovery' => false];
        }

        $remaining = RecoveryCodes::consume($member->recoveryCodes(), $code);

        if ($remaining !== null) {
            $member->forceFill(['mfa_recovery_codes' => $remaining])->save();
            $this->sessions->completeLogin($request, $member, $remember);

            return ['ok' => true, 'member' => $member, 'used_recovery' => true];
        }

        return ['ok' => false, 'member' => $member, 'used_recovery' => false];
    }

    /**
     * Hesabın varlığını belli etmeden parola sıfırlama bağlantısı gönderir.
     */
    public function sendPasswordResetLink(string $email): void
    {
        $parsed = MemberEmail::tryParse($email);

        if (! $parsed instanceof MemberEmail || BlockedEmail::isBlocked($parsed)) {
            return;
        }

        $member = Member::query()->byEmail($parsed)->first();

        if (! $member instanceof Member || ! $member->canSignIn()) {
            return;
        }

        Password::broker('members')->sendResetLink(['email' => $member->email]);
    }

    /**
     * Parolayı yeniler; Member::updated dinleyicisi tüm açık üye oturumlarını kapatır.
     */
    public function resetPassword(string $email, string $token, string $password): string
    {
        $parsed = MemberEmail::tryParse($email);

        if (! $parsed instanceof MemberEmail || BlockedEmail::isBlocked($parsed)) {
            return Password::INVALID_TOKEN;
        }

        $status = Password::broker('members')->reset(
            [
                'email' => $parsed->value(),
                'token' => $token,
                'password' => $password,
                'password_confirmation' => $password,
            ],
            static function (Member $member, string $newPassword): void {
                if (! $member->canSignIn()) {
                    return;
                }

                $member->forceFill([
                    'password' => $newPassword,
                    'remember_token' => Str::random(60),
                ])->save();
            },
        );

        return is_string($status) ? $status : Password::INVALID_TOKEN;
    }

    /**
     * Profil bilgilerini günceller.
     */
    public function updateProfile(Member $member, string $fullName, ?string $city, ?string $phoneE164): void
    {
        $member->fill([
            'full_name' => $fullName,
            'city' => $city,
            'phone_e164' => $phoneE164,
        ])->save();
    }

    /**
     * Parolayı günceller; üyenin mevcut oturumu açık kalır, diğer tüm açık üye oturumları kapatılır.
     */
    public function updatePassword(Request $request, Member $member, string $newPassword): void
    {
        $member->forceFill([
            'password' => $newPassword,
            'remember_token' => Str::random(60),
        ])->save();

        $this->sessions->syncPasswordHash($request, $member);
    }
}
