<?php

declare(strict_types=1);

namespace App\Support\Members;

use App\Models\BlockedEmail;
use App\Models\ConsentText;
use App\Models\Member;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use JsonException;

/**
 * Bir site üyesinin kişisel verilerinin makinece okunur KVKK JSON dışa aktarımı (#64, TG-SEC-15).
 * Parola özeti, remember_token, MFA gizli anahtarı ve kurtarma kodları dışa aktarımda yer almaz.
 */
final readonly class MemberDataExport
{
    public const string FORMAT_VERSION = '1';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Member $member, ?DateTimeInterface $now = null): array
    {
        $consent = $member->consent_version === null
            ? null
            : ConsentText::query()->where('version', $member->consent_version)->first();
        $blocked = $member->email === null
            ? null
            : BlockedEmail::query()->where('email', $member->email)->first();

        return [
            'bicim_surumu' => self::FORMAT_VERSION,
            'disari_aktarma_tarihi' => $this->iso($now ?? CarbonImmutable::now()),
            'veri_sorumlusu_notu' => 'Bu dosya, aykuttosun.org site üyeliği kapsamında sizin hakkınızda tutulan kişisel verileri içerir.',
            'uye' => [
                'kimlik' => $member->id,
                'ad_soyad' => $member->full_name,
                'eposta' => $member->email,
                'eposta_dogrulandi' => $this->iso($member->email_verified_at),
                'sehir' => $member->city,
                'telefon' => $member->phone_e164,
                'iki_adimli_dogrulama_etkin' => $member->hasMfaEnabled(),
                'iki_adimli_dogrulama_tarihi' => $this->iso($member->mfa_confirmed_at),
                'durum' => $member->status()->getLabel(),
                'engellendi' => $this->iso($member->blocked_at),
                'son_giris' => $this->iso($member->last_login_at),
                'kayit_tarihi' => $this->iso($member->created_at),
                'son_guncelleme' => $this->iso($member->updated_at),
                'anonimlestirildi' => $this->iso($member->anonymized_at),
            ],
            'riza' => [
                'surum' => $member->consent_version,
                'metin' => $consent?->checkbox_text,
                'tarih' => $this->iso($member->consented_at),
            ],
            'eposta_engelleme' => $blocked instanceof BlockedEmail ? [
                'neden' => $blocked->reason,
                'tarih' => $this->iso($blocked->created_at),
            ] : null,
        ];
    }

    /**
     * @psalm-taint-escape html
     * @psalm-taint-escape has_quotes
     *
     * @throws JsonException
     */
    public function json(Member $member): string
    {
        return json_encode(
            $this->toArray($member),
            JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT,
        );
    }

    public static function filename(Member $member, ?DateTimeInterface $now = null): string
    {
        return 'uye-'.$member->id.'-verileri-'.CarbonImmutable::instance($now ?? CarbonImmutable::now())->format('Y-m-d').'.json';
    }

    private function iso(?DateTimeInterface $moment): ?string
    {
        return $moment instanceof DateTimeInterface ? CarbonImmutable::instance($moment)->utc()->toIso8601ZuluString() : null;
    }
}
