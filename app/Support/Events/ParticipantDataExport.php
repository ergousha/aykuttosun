<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Models\BlockedNumber;
use App\Models\ConsentText;
use App\Models\EventRegistration;
use App\Models\Participant;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use JsonException;

/**
 * Bir katılımcının bütün verisinin makinece okunur dışa aktarımı (TG-SEC-15 "Admin, bir katılımcının tüm verisini
 * dışa aktarabilir"; KVKK m. 11 erişim hakkı; docs/kararlar.md K-D1-08). JSON: kişi, başvuruları (etkinlik, durum,
 * kaynak, not, karar, rıza sürümü/metni/zamanı), engelleme kaydı. Yalnızca Admin (ParticipantPolicy::exportData);
 * işlem denetim kaydına yazılır (değer değil, yalnızca hedef ve sayı).
 */
final readonly class ParticipantDataExport
{
    public const string FORMAT_VERSION = '1';

    /**
     * @return array<string, mixed>
     */
    public function toArray(Participant $participant, ?DateTimeInterface $now = null): array
    {
        $registrations = EventRegistration::query()->where('participant_id', $participant->id)
            ->with(['event' => static fn ($events) => $events->select(['id', 'title', 'slug', 'starts_at', 'medium'])])
            ->orderBy('created_at')->orderBy('id')->get();
        $texts = ConsentText::query()->whereIn('version', $registrations->pluck('consent_version')->filter()->unique()->values())->pluck('checkbox_text', 'version');
        $blocked = $participant->phone_e164 === null ? null : BlockedNumber::query()->where('phone_e164', $participant->phone_e164)->first();

        return [
            'bicim_surumu' => self::FORMAT_VERSION,
            'disari_aktarma_tarihi' => self::iso($now ?? CarbonImmutable::now()),
            'veri_sorumlusu_notu' => 'Bu dosya, etkinlik katılım talepleri kapsamında sizin hakkınızda tutulan bütün kişisel verileri içerir.',
            'katilimci' => [
                'kimlik' => $participant->id,
                'ad_soyad' => $participant->full_name,
                'telefon' => $participant->phone_e164,
                'eposta' => $participant->email,
                'ilk_kayit' => self::iso($participant->created_at),
                'son_guncelleme' => self::iso($participant->updated_at),
                'anonimlestirildi' => self::iso($participant->anonymized_at),
            ],
            'engelleme' => $blocked instanceof BlockedNumber ? ['neden' => $blocked->reason, 'tarih' => self::iso($blocked->created_at)] : null,
            'basvurular' => $registrations->map(static fn (EventRegistration $registration): array => [
                'kimlik' => $registration->id,
                'etkinlik' => [
                    'baslik' => $registration->event->title,
                    'adres' => $registration->event->path(),
                    'baslangic' => self::iso($registration->event->starts_at),
                    'mecra' => $registration->event->medium->getLabel(),
                ],
                'ad_soyad' => $registration->full_name,
                'telefon' => $registration->phone_e164,
                'eposta' => $registration->email,
                'sehir' => $registration->city,
                'katilim_notu' => $registration->note,
                'sonraki_oturumlar' => $registration->wants_continuation,
                'durum' => $registration->status->getLabel(),
                'kaynak' => $registration->source->getLabel(),
                'basvuru_tarihi' => self::iso($registration->created_at),
                'karar_tarihi' => self::iso($registration->decided_at),
                'karar_notu' => $registration->decision_note,
                'riza' => [
                    'surum' => $registration->consent_version,
                    'metin' => $registration->consent_version === null ? null : $texts->get($registration->consent_version),
                    'yontem' => $registration->consent_method?->getLabel(),
                    'tarih' => self::iso($registration->consented_at),
                    'geri_alindi' => self::iso($registration->consent_withdrawn_at),
                ],
                'anonimlestirildi' => self::iso($registration->anonymized_at),
            ])->values()->all(),
        ];
    }

    /**
     * @throws JsonException
     */
    public function json(Participant $participant): string
    {
        return json_encode($this->toArray($participant), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    public static function filename(Participant $participant, ?DateTimeInterface $now = null): string
    {
        return 'katilimci-'.$participant->id.'-verileri-'.CarbonImmutable::instance($now ?? CarbonImmutable::now())->format('Y-m-d').'.json';
    }

    private static function iso(?DateTimeInterface $moment): ?string
    {
        return $moment instanceof DateTimeInterface ? CarbonImmutable::instance($moment)->utc()->toIso8601ZuluString() : null;
    }
}
