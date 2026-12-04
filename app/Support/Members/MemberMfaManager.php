<?php

declare(strict_types=1);

namespace App\Support\Members;

use App\Domain\Members\RecoveryCodes;
use App\Domain\Members\Totp;
use App\Models\Member;
use App\Support\Site\QrCode;
use App\Support\Site\SiteShell;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Üye isteğe bağlı iki adımlı doğrulama (TOTP MFA) yönetimi (#64):
 * - Yerel SVG QR kod üretimi (App\Support\Site\QrCode, dış servise istek yok, CSP uyumlu).
 * - Doğrulanmamış kurulum anahtarı oturumda tutulur; 6 haneli kod doğrulandığında şifreli olarak kaydedilir.
 * - Şifreli tek kullanımlık kurtarma kodları üretme, yenileme ve MFA'yı devre dışı bırakma.
 */
final readonly class MemberMfaManager
{
    public const string SETUP_SECRET_KEY = 'member_mfa.setup_secret';

    public const string FLASH_RECOVERY_CODES = 'member_mfa.recovery_codes';

    public function __construct(
        private QrCode $qrCode,
        private SiteShell $shell,
    ) {}

    public function startSetup(Request $request, Member $member): void
    {
        if ($member->hasMfaEnabled()) {
            return;
        }

        $request->session()->put(self::SETUP_SECRET_KEY, Totp::generateSecret());
    }

    /**
     * @return array{secret: string, formatted_secret: string, qr_svg: string}|null
     */
    public function pendingSetup(Request $request, Member $member): ?array
    {
        if ($member->hasMfaEnabled()) {
            $request->session()->forget(self::SETUP_SECRET_KEY);

            return null;
        }

        $secret = $request->session()->get(self::SETUP_SECRET_KEY);

        if (! is_string($secret) || $secret === '') {
            return null;
        }

        $account = $member->email ?? 'uye-'.$member->id;
        $uri = Totp::provisioningUri($this->shell->siteName(), $account, $secret);

        return [
            'secret' => $secret,
            'formatted_secret' => Totp::formatSecretForDisplay($secret),
            'qr_svg' => $this->qrCode->svg($uri),
        ];
    }

    /**
     * @return list<string>|null Başarılıysa yeni kurtarma kodları; kod geçersizse null.
     */
    public function confirmSetup(Request $request, Member $member, string $code): ?array
    {
        $secret = $request->session()->get(self::SETUP_SECRET_KEY);

        if (! is_string($secret) || $secret === '' || ! Totp::verify($secret, $code, Carbon::now()->getTimestamp())) {
            return null;
        }

        $codes = RecoveryCodes::generate();

        $member->forceFill([
            'mfa_secret' => $secret,
            'mfa_recovery_codes' => $codes,
            'mfa_confirmed_at' => Carbon::now(),
        ])->save();

        $request->session()->forget(self::SETUP_SECRET_KEY);

        return $codes;
    }

    /**
     * @return list<string>
     */
    public function regenerateRecoveryCodes(Member $member): array
    {
        $codes = RecoveryCodes::generate();

        $member->forceFill(['mfa_recovery_codes' => $codes])->save();

        return $codes;
    }

    public function disable(Request $request, Member $member): void
    {
        $request->session()->forget(self::SETUP_SECRET_KEY);

        $member->forceFill([
            'mfa_secret' => null,
            'mfa_recovery_codes' => null,
            'mfa_confirmed_at' => null,
        ])->save();
    }
}
