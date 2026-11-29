<?php

declare(strict_types=1);

namespace App\Domain\Publishing;

use DateTimeImmutable;
use DateTimeInterface;

/**
 * Yayın durumu geçişlerinin tek kaynağı (TG-APP-02).
 *
 * Geçişler:
 *   Taslak       → Zamanlanmış, Yayında, Arşiv
 *   Zamanlanmış  → Taslak, Yayında, Arşiv
 *   Yayında      → Taslak, Zamanlanmış, Arşiv
 *   Arşiv        → Taslak, Yayında
 * Aynı duruma "geçiş" her zaman serbesttir (yalnızca tarih kuralları uygulanır).
 *
 * published_at kuralları:
 *   - Yayında: tarih boşsa şimdi atanır; geçmiş tarih korunur (geriye tarihli yayın, ör. veri aktarımı);
 *     ileri tarih verilirse içerik Zamanlanmış olur (bu yüzden Arşiv'den ileri tarihle Yayında'ya geçilemez).
 *   - Zamanlanmış: tarih zorunludur ve geçiş anında ileri bir tarih olmalıdır. Tarihi geldiğinde içerik
 *     ayrı bir işleme gerek kalmadan görünür (visibility, TG-DB-04); bu yüzden kayıtlı bir Zamanlanmış
 *     içeriğin tarihi sonradan geçmiş olabilir ve bu geçerli bir durumdur.
 *   - Taslak ve Arşiv: tarih olduğu gibi korunur.
 */
final class PublicationStateMachine
{
    /** @var array<string, list<ContentStatus>> */
    private const array TRANSITIONS = [
        'draft' => [ContentStatus::Scheduled, ContentStatus::Published, ContentStatus::Archived],
        'scheduled' => [ContentStatus::Draft, ContentStatus::Published, ContentStatus::Archived],
        'published' => [ContentStatus::Draft, ContentStatus::Scheduled, ContentStatus::Archived],
        'archived' => [ContentStatus::Draft, ContentStatus::Published],
    ];

    /**
     * @return list<ContentStatus> $from durumundan gidilebilen durumlar ($from dahil)
     */
    public function allowedTargets(ContentStatus $from): array
    {
        return [$from, ...self::TRANSITIONS[$from->value]];
    }

    public function canTransition(ContentStatus $from, ContentStatus $to): bool
    {
        return in_array($to, $this->allowedTargets($from), true);
    }

    /**
     * Geçişi doğrular ve kaydedilecek durumu/tarihi döndürür.
     *
     * @param  bool  $dateChanged  durum aynı kalsa da tarih değiştiyse (Zamanlanmış içerikte) tarih kuralı uygulanır
     *
     * @throws InvalidPublicationException
     */
    public function transition(
        ContentStatus $from,
        ContentStatus $to,
        ?DateTimeInterface $publishedAt,
        DateTimeInterface $now,
        bool $dateChanged = true,
    ): PublicationState {
        if (! $this->canTransition($from, $to)) {
            throw InvalidPublicationException::transitionNotAllowed($from, $to);
        }

        $date = $publishedAt instanceof DateTimeInterface ? DateTimeImmutable::createFromInterface($publishedAt) : null;
        $current = DateTimeImmutable::createFromInterface($now);

        return match ($to) {
            ContentStatus::Published => $date instanceof DateTimeImmutable && $date > $current
                ? $this->publishLater($from, $date)
                : new PublicationState(ContentStatus::Published, $date ?? $current),
            ContentStatus::Scheduled => $this->schedule($from, $date, $current, $dateChanged),
            ContentStatus::Draft, ContentStatus::Archived => new PublicationState($to, $date),
        };
    }

    /**
     * Ziyaretçiye görünür mü? HasPublication::scopeVisible() ile aynı kural (TG-DB-04).
     */
    public function isVisible(ContentStatus $status, ?DateTimeInterface $publishedAt, DateTimeInterface $now): bool
    {
        return in_array($status, ContentStatus::visibleCases(), true)
            && $publishedAt instanceof DateTimeInterface
            && $publishedAt <= $now;
    }

    /**
     * Panelde gösterilecek durum: tarihi gelmiş Zamanlanmış içerik fiilen Yayında'dır.
     */
    public function effectiveStatus(ContentStatus $status, ?DateTimeInterface $publishedAt, DateTimeInterface $now): ContentStatus
    {
        if ($status === ContentStatus::Scheduled && $this->isVisible($status, $publishedAt, $now)) {
            return ContentStatus::Published;
        }

        return $status;
    }

    /**
     * Yayında + ileri tarih = Zamanlanmış. Hedef fiilen Zamanlanmış olduğundan o geçişin kuralı uygulanır: arşivden
     * doğrudan zamanlamaya izin yoktur (K-A2-02, K-CD-05).
     */
    private function publishLater(ContentStatus $from, DateTimeImmutable $date): PublicationState
    {
        if (! $this->canTransition($from, ContentStatus::Scheduled)) {
            throw InvalidPublicationException::cannotScheduleFrom($from);
        }

        return new PublicationState(ContentStatus::Scheduled, $date);
    }

    private function schedule(ContentStatus $from, ?DateTimeImmutable $date, DateTimeImmutable $now, bool $dateChanged): PublicationState
    {
        if (! $date instanceof DateTimeImmutable) {
            throw InvalidPublicationException::scheduleDateMissing();
        }

        $isNewSchedule = $from !== ContentStatus::Scheduled || $dateChanged;

        if ($isNewSchedule && $date <= $now) {
            throw InvalidPublicationException::scheduleDateNotInFuture();
        }

        return new PublicationState(ContentStatus::Scheduled, $date);
    }
}
