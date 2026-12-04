<?php

declare(strict_types=1);

namespace App\Support\Members;

use App\Domain\Events\PhoneCountries;
use App\Models\Member;
use App\Support\Events\ConsentNotice;
use App\Support\Events\EventCatalog;
use App\Support\Http\Turnstile;
use App\Support\Site\PageMeta;
use App\Support\Zoom\JoinButtonState;
use App\Support\Zoom\ZoomConfig;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;

/**
 * Site üyelik ve hesap yönetimi görünümlerini hazırlar (#64, #65). Tüm sayfalar noindex taşır.
 */
final readonly class MemberPages
{
    public function __construct(
        private EventCatalog $events,
        private ZoomConfig $zoomConfig,
    ) {}

    public function register(?ConsentNotice $notice, Turnstile $turnstile): View
    {
        return view('site.uyelik.kayit', [
            'meta' => new PageMeta(
                title: 'Üye Ol',
                description: 'Aykut Tosun sitesinde yeni üyelik hesabı oluşturun.',
                canonicalPath: '/kayit',
                noindex: true,
            ),
            'notice' => $notice,
            'countries' => $this->countries(),
            'botFake' => $turnstile->usesFake(),
            'botSiteKey' => $turnstile->siteKey(),
        ]);
    }

    public function verifyNotice(Member $member): View
    {
        return view('site.uyelik.eposta-dogrula', [
            'meta' => new PageMeta(
                title: 'E-posta Doğrulama',
                canonicalPath: '/eposta-dogrula',
                noindex: true,
            ),
            'member' => $member,
        ]);
    }

    public function login(?string $intended = null): View
    {
        return view('site.uyelik.giris', [
            'meta' => new PageMeta(
                title: 'Üye Girişi',
                description: 'Aykut Tosun üye hesabınızla giriş yapın.',
                canonicalPath: '/giris',
                noindex: true,
            ),
            'intended' => $intended,
        ]);
    }

    public function mfaChallenge(Member $member): View
    {
        return view('site.uyelik.mfa-dogrulama', [
            'meta' => new PageMeta(
                title: 'İki Adımlı Doğrulama',
                canonicalPath: '/giris/dogrulama',
                noindex: true,
            ),
            'member' => $member,
        ]);
    }

    public function forgotPassword(): View
    {
        return view('site.uyelik.parola-sifirla-istek', [
            'meta' => new PageMeta(
                title: 'Parola Sıfırlama',
                canonicalPath: '/parola-sifirla',
                noindex: true,
            ),
        ]);
    }

    public function resetPassword(string $token, string $email): View
    {
        return view('site.uyelik.parola-sifirla-form', [
            'meta' => new PageMeta(
                title: 'Yeni Parola Belirle',
                canonicalPath: '/parola-sifirla',
                noindex: true,
            ),
            'token' => $token,
            'email' => $email,
        ]);
    }

    /**
     * @param  array{secret: string, formatted_secret: string, qr_svg: string}|null  $mfaSetup
     * @param  list<string>|null  $freshRecoveryCodes
     */
    public function account(Member $member, ?array $mfaSetup, ?array $freshRecoveryCodes): View
    {
        $now = Carbon::now();
        $windowMinutes = $this->zoomConfig->joinWindowMinutes();
        $registrations = $this->events->registrationsForMember($member);
        $joinButtons = [];

        foreach ($registrations as $registration) {
            $event = $registration->event;
            $eventVisible = $event !== null && ! $event->trashed() && $event->isVisible();
            $joinButtons[$registration->id] = JoinButtonState::forEventModel(
                $event,
                $eventVisible,
                $registration,
                $windowMinutes,
                $now,
            );
        }

        return view('site.uyelik.hesabim', [
            'meta' => new PageMeta(
                title: 'Hesabım',
                canonicalPath: '/hesabim',
                noindex: true,
            ),
            'member' => $member,
            'countries' => $this->countries(),
            'mfaSetup' => $mfaSetup,
            'freshRecoveryCodes' => $freshRecoveryCodes,
            'remainingRecoveryCount' => count($member->recoveryCodes()),
            'registrations' => $registrations,
            'joinButtons' => $joinButtons,
        ]);
    }

    /**
     * @return array<string, array<string, string>>
     */
    private function countries(): array
    {
        return [
            'Sık kullanılanlar' => PhoneCountries::preferred(),
            'Diğer ülkeler' => PhoneCountries::others(),
        ];
    }
}
