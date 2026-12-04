<?php

declare(strict_types=1);

namespace App\Support\Members;

use App\Events\MemberAnonymized;
use App\Models\EmailDelivery;
use App\Models\EventRegistration;
use App\Models\Member;
use App\Support\Auth\SessionTerminator;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Site üyesinin kişisel verilerini kalıcı olarak anonimleştirir (KVKK hakkı, TG-SEC-15, #64, #65):
 * - Ad soyad, e-posta, şehir, telefon, MFA gizli anahtarı ve kurtarma kodları silinir.
 * - Üyeye bağlı etkinlik başvurularındaki kişisel veriler anonimleştirilir (sayısal özet kalır).
 * - email_deliveries satırlarındaki hassas bağlar (member_id, event_registration_id, error_summary) temizlenir.
 * - Parola rastgele değere çekilir, hesap pasifleştirilir, tüm açık oturumlar ve parola sıfırlama
 *   belirteçleri temizlenir.
 * - Tekrar çağrılması zararsızdır; ardından MemberAnonymized olayı yayınlanır.
 */
final readonly class MemberAnonymizer
{
    public function __construct(
        private ConnectionInterface $db,
        private SessionTerminator $sessions,
    ) {}

    public function anonymize(Member $member, ?DateTimeInterface $at = null): void
    {
        $at = CarbonImmutable::instance($at ?? Carbon::now());
        $oldEmail = $member->email;

        $this->db->transaction(function () use ($member, $at, $oldEmail): void {
            if (is_string($oldEmail) && $oldEmail !== '') {
                $this->db->table('member_password_reset_tokens')->where('email', $oldEmail)->delete();
            }

            $registrationIds = EventRegistration::query()
                ->where('member_id', $member->id)
                ->pluck('id')
                ->map(static fn (mixed $id): int => (int) $id)
                ->all();

            if ($registrationIds !== []) {
                EventRegistration::query()->whereKey($registrationIds)->update([
                    'full_name' => null,
                    'phone_e164' => null,
                    'email' => null,
                    'city' => null,
                    'note' => null,
                    'decision_note' => null,
                    'anonymized_at' => $at,
                ]);
            }

            EmailDelivery::query()
                ->where(static function ($query) use ($member, $registrationIds): void {
                    $query->where('member_id', $member->id);

                    if ($registrationIds !== []) {
                        $query->orWhereIn('event_registration_id', $registrationIds);
                    }
                })
                ->update([
                    'member_id' => null,
                    'event_registration_id' => null,
                    'error_summary' => null,
                ]);

            $member->forceFill([
                'full_name' => null,
                'email' => null,
                'email_verified_at' => null,
                'password' => Str::random(64),
                'remember_token' => null,
                'city' => null,
                'phone_e164' => null,
                'mfa_secret' => null,
                'mfa_recovery_codes' => null,
                'mfa_confirmed_at' => null,
                'is_active' => false,
                'anonymized_at' => $member->anonymized_at ?? $at,
            ])->save();
        });

        $this->sessions->terminateMember($member);
        MemberAnonymized::dispatch($member->id);
    }
}
