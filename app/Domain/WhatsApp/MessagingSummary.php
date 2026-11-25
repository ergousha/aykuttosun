<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

/**
 * Etkinlik sonu özeti (İG §4.7.5): toplam başvuru, onaylanan katılımcı, mesajı başarıyla iletilen kişi ve iletilemeyen
 * kayıt sayıları; ayrıca sırada/okunan/henüz gönderilmeyen. Kişi başına SON denemenin durumu sayılır (yeniden
 * gönderimle iletilen kişi iletilemeyenlerden çıkar).
 */
final readonly class MessagingSummary
{
    /**
     * @param  array<string, int>  $latestStatusCounts  DeliveryStatus değeri → kişi sayısı (son deneme)
     */
    public function __construct(
        public int $totalRegistrations,
        public int $approved,
        public array $latestStatusCounts,
        public int $approvedWithoutMessage,
    ) {}

    public function count(DeliveryStatus $status): int
    {
        return $this->latestStatusCounts[$status->value] ?? 0;
    }

    /** İletildi + Okundu. */
    public function delivered(): int
    {
        return $this->count(DeliveryStatus::Delivered) + $this->count(DeliveryStatus::Read);
    }

    public function read(): int
    {
        return $this->count(DeliveryStatus::Read);
    }

    public function failed(): int
    {
        return $this->count(DeliveryStatus::Failed);
    }

    /** Sonucu bekleyen: bekliyor + sırada + gönderildi (henüz iletim bildirimi yok). */
    public function inProgress(): int
    {
        return $this->count(DeliveryStatus::Pending) + $this->count(DeliveryStatus::Queued) + $this->count(DeliveryStatus::Sent);
    }

    /** Onaylı olup bu türden hiç mesaj kaydı olmayan kişi. */
    public function notSent(): int
    {
        return $this->approvedWithoutMessage;
    }

    /**
     * İletilenlerin onaylılara oranı (yüzde, tam sayı); onaylı yoksa null.
     */
    public function deliveryRate(): ?int
    {
        return $this->approved === 0 ? null : (int) round($this->delivered() * 100 / $this->approved);
    }
}
