<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Bir etkinliğin belirli bir andaki durumu ve başvuru penceresinin açık olup olmadığı (#65).
 * Saf hesaplamadır; model App\Models\Event::availability() ile kurar. Kontenjan kontrolü kaldırılmıştır.
 *
 * Kapalıysa nedeni (öncelik sırasıyla): kayıt gerekmez → iptal → tamamlandı → henüz açılmadı → son başvuru geçti.
 */
final readonly class EventAvailability
{
    public function __construct(
        public EventMedium $medium,
        public bool $registrationRequired,
        public bool $cancelled,
        public EventSchedule $schedule,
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

        if ($this->requiresRegistration() && ! $this->closure() instanceof RegistrationClosure) {
            return EventStatus::RegistrationOpen;
        }

        return EventStatus::Planned;
    }

    /**
     * Başvurunun kapalı olma nedeni; null ise başvuru alınır.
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

    /**
     * "Yaklaşan Etkinlikler" listesinde mi? Bitene kadar (iptal edilmiş olsa da, rozetiyle) listede kalır.
     */
    public function isUpcoming(): bool
    {
        return ! $this->schedule->isOver($this->now);
    }
}
