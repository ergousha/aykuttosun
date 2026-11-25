<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Bir etkinliğin belirli bir andaki durumu ve başvuru formunun açık olup olmadığı (İG §4.7.1–4.7.2, TG §9.3
 * "Etkinlik durumu, son başvuru ve kontenjan kuralları"). Saf hesaplamadır; model App\Models\Event::availability()
 * ile kurar.
 *
 * Form kapalıysa nedeni (öncelik sırasıyla): kayıt gerekmez → iptal → tamamlandı → henüz açılmadı → son başvuru
 * geçti → kontenjan doldu. Kontenjan yalnızca Onaylandı durumundaki başvurularla dolar (Yedek Liste ve bekleyenler
 * yer tutmaz).
 */
final readonly class EventAvailability
{
    /**
     * @param  int|null  $capacity  null: sınırsız
     */
    public function __construct(
        public EventMedium $medium,
        public bool $registrationRequired,
        public bool $cancelled,
        public EventSchedule $schedule,
        public ?int $capacity,
        public int $approvedCount,
        public DateTimeInterface $now,
    ) {}

    public function status(): EventStatus
    {
        if ($this->cancelled) {
            return EventStatus::Cancelled;
        }

        if ($this->schedule->isOver($this->now)) {
            return EventStatus::Completed;
        }

        if ($this->requiresRegistration()) {
            if ($this->isFull()) {
                return EventStatus::Full;
            }

            if (! $this->closure() instanceof RegistrationClosure) {
                return EventStatus::RegistrationOpen;
            }
        }

        return EventStatus::Planned;
    }

    /**
     * Formun kapalı olma nedeni; null ise başvuru alınır.
     */
    public function closure(): ?RegistrationClosure
    {
        $now = $this->now->getTimestamp();

        return match (true) {
            ! $this->requiresRegistration() => RegistrationClosure::NotRequired,
            $this->cancelled => RegistrationClosure::Cancelled,
            $this->schedule->isOver($this->now) => RegistrationClosure::Completed,
            $this->schedule->registrationOpensAt instanceof CarbonImmutable && $now < $this->schedule->registrationOpensAt->getTimestamp() => RegistrationClosure::NotYetOpen,
            $now >= $this->schedule->effectiveRegistrationClosesAt()->getTimestamp() => RegistrationClosure::DeadlinePassed,
            $this->isFull() => RegistrationClosure::Full,
            default => null,
        };
    }

    public function isRegistrationOpen(): bool
    {
        return ! $this->closure() instanceof RegistrationClosure;
    }

    public function requiresRegistration(): bool
    {
        return $this->medium->registrationRule()->resolve($this->registrationRequired);
    }

    public function isFull(): bool
    {
        return $this->capacity !== null && $this->approvedCount >= $this->capacity;
    }

    /**
     * Kalan yer; sınırsız kontenjanda null.
     */
    public function remainingSeats(): ?int
    {
        return $this->capacity === null ? null : max(0, $this->capacity - $this->approvedCount);
    }

    /**
     * "Yaklaşan Etkinlikler" listesinde mi? Bitene kadar (iptal edilmiş olsa da, rozetiyle) listede kalır.
     */
    public function isUpcoming(): bool
    {
        return ! $this->schedule->isOver($this->now);
    }
}
