<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\ParticipantRetention;
use App\Domain\Settings\Settings;
use App\Events\ParticipantAnonymized;
use App\Models\EventRegistration;
use App\Models\Participant;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Carbon;

/**
 * Katılımcının kişisel verisini siler, sayısal özeti bırakır (TG-SEC-15). İki kullanıcı:
 *   - Zamanlanmış anonimleştirme (D3): $anonymizer->anonymizeDue() — son etkinliğinden
 *     participants.anonymize_after_months ay (varsayılan 12) geçen herkes.
 *   - Admin'in "katılımcının verisini sil" işlemi (D1/D3 ekranı, ParticipantPolicy::erase): $anonymizer->anonymize($p).
 *
 * Silinenler: katılımcının ad, telefon, e-posta; tüm başvurularında ad, telefon, e-posta, şehir, not ve karar notu.
 * Kalanlar: satırlar, etkinlik, durum, kaynak, rıza sürümü ve zamanı, tarihler (etkinlik özet raporu ve müdavim sayısı
 * bozulmaz). Engellenenler listesine dokunulmaz. İşlem tek veritabanı işlemidir; ardından
 * App\Events\ParticipantAnonymized yayınlanır (gönderim kayıtlarındaki veriyi D2 siler). Tekrar çağrılması zararsızdır.
 */
final readonly class ParticipantAnonymizer
{
    public function __construct(
        private ConnectionInterface $db,
        private Settings $settings,
    ) {}

    public function anonymize(Participant $participant, ?DateTimeInterface $at = null): void
    {
        $at = CarbonImmutable::instance($at ?? Carbon::now());

        /** @var list<int> $registrationIds */
        $registrationIds = $this->db->transaction(static function () use ($participant, $at): array {
            $ids = EventRegistration::query()->where('participant_id', $participant->id)->pluck('id')->map(static fn (mixed $id): int => (int) $id)->all();

            EventRegistration::query()->whereKey($ids)->update([
                'full_name' => null,
                'phone_e164' => null,
                'email' => null,
                'city' => null,
                'note' => null,
                'decision_note' => null,
                'anonymized_at' => $at,
            ]);

            $participant->forceFill([
                'phone_e164' => null,
                'full_name' => null,
                'email' => null,
                'anonymized_at' => $participant->anonymized_at ?? $at,
            ])->save();

            return array_values($ids);
        });

        ParticipantAnonymized::dispatch($participant->id, $registrationIds);
    }

    /**
     * Süresi dolan herkesi anonimleştirir; sayısını döndürür.
     */
    public function anonymizeDue(?DateTimeInterface $now = null): int
    {
        $now ??= Carbon::now();
        $cutoff = ParticipantRetention::cutoff($now, ParticipantRetention::months($this->settings->get(ParticipantRetention::SETTING)));
        $count = 0;

        Participant::query()->dueForAnonymization($cutoff)->orderBy('id')->chunkById(100, function ($participants) use ($now, &$count): void {
            foreach ($participants as $participant) {
                $this->anonymize($participant, $now);
                $count++;
            }
        });

        return $count;
    }
}
