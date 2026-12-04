<?php

declare(strict_types=1);

namespace App\Support\Members;

use App\Domain\Events\EventSettings;
use App\Domain\Events\PhoneNumber;
use App\Domain\Members\MemberEmail;
use App\Domain\Settings\Settings;
use App\Models\BlockedEmail;
use App\Models\ConsentText;
use App\Models\Member;
use App\Models\Page;
use App\Support\Events\ConsentNotice;
use App\Support\Http\Turnstile;
use Illuminate\Support\Carbon;

/**
 * Site üyeliği kaydı ve e-posta doğrulama akışı (#64): bal küpü, Turnstile, KVKK onay sürümü, engellenen e-posta
 * denetimi, isteğe bağlı telefon numarası (E.164) ve imzalı doğrulama e-postası gönderimi.
 */
final readonly class MemberRegistrar
{
    public const string STATUS_OK = 'ok';

    public const string STATUS_BOT_FAILED = 'bot_failed';

    public const string STATUS_CONSENT_OUTDATED = 'consent_outdated';

    public const string STATUS_BLOCKED = 'blocked';

    public const string STATUS_DUPLICATE = 'duplicate';

    public function __construct(
        private Settings $settings,
        private Turnstile $turnstile,
    ) {}

    public function consentNotice(): ?ConsentNotice
    {
        $text = ConsentText::current();

        if (! $text instanceof ConsentText) {
            return null;
        }

        $page = $text->privacyPage;

        if (! $page instanceof Page || $page->trashed() || ! $page->isVisible()) {
            $slug = $this->settings->string(EventSettings::PRIVACY_PAGE_SLUG, EventSettings::PRIVACY_PAGE_DEFAULT_SLUG);
            $page = Page::query()->visible()->where('slug', $slug)->first();

            if (! $page instanceof Page) {
                return null;
            }
        }

        return new ConsentNotice($text->version, $text->checkbox_text, $page->path());
    }

    /**
     * @param  array{full_name: string, email: string, password: string, city: ?string, phone: ?PhoneNumber, consent_version: string, honeypot: string, turnstile_token: ?string}  $data
     * @return array{status: string, member: ?Member}
     */
    public function register(array $data, ?string $ip): array
    {
        if ($data['honeypot'] !== '' || ! $this->turnstile->verify($data['turnstile_token'], $ip)) {
            return ['status' => self::STATUS_BOT_FAILED, 'member' => null];
        }

        $notice = $this->consentNotice();

        if (! $notice instanceof ConsentNotice || $data['consent_version'] !== $notice->version) {
            return ['status' => self::STATUS_CONSENT_OUTDATED, 'member' => null];
        }

        $email = MemberEmail::parse($data['email']);

        if (BlockedEmail::isBlocked($email)) {
            return ['status' => self::STATUS_BLOCKED, 'member' => null];
        }

        if (Member::query()->byEmail($email)->exists()) {
            return ['status' => self::STATUS_DUPLICATE, 'member' => null];
        }

        $member = new Member([
            'full_name' => $data['full_name'],
            'email' => $email->value(),
            'password' => $data['password'],
            'city' => $data['city'],
            'phone_e164' => $data['phone']?->e164(),
            'is_active' => true,
        ]);
        $member->forceFill([
            'consent_version' => $notice->version,
            'consented_at' => Carbon::now(),
        ]);
        $member->save();

        $member->sendEmailVerificationNotification();

        return ['status' => self::STATUS_OK, 'member' => $member];
    }

    public function findById(int $id): ?Member
    {
        return Member::query()->find($id);
    }

    public function verifyEmail(Member $member, string $hash): bool
    {
        if (! $member->canSignIn() || BlockedEmail::isBlocked($member->email)) {
            return false;
        }

        if (! hash_equals(hash('sha256', $member->getEmailForVerification()), $hash)) {
            return false;
        }

        if (! $member->hasVerifiedEmail()) {
            $member->markEmailAsVerified();
        }

        return true;
    }

    public function resendVerification(Member $member): bool
    {
        if ($member->hasVerifiedEmail() || ! $member->canSignIn() || BlockedEmail::isBlocked($member->email)) {
            return false;
        }

        $member->sendEmailVerificationNotification();

        return true;
    }
}
