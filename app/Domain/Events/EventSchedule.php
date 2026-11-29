<?php

declare(strict_types=1);

namespace App\Domain\Events;

use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Etkinliğin zaman kuralları (İG §4.7.1–4.7.2). Anlar UTC saklanır; gösterim Europe/Istanbul (plan §4.1).
 *
 * - Bitiş isteğe bağlıdır (eski sitede "bitis" yoktu olabilir): bitişsiz etkinlik OPEN_ENDED_MINUTES sürer sayılır.
 * - Son başvuru boşsa başlangıç anıdır; açılış boşsa başvuru yayınla birlikte açıktır.
 * - Etkinlik bitince "Yaklaşan Etkinlikler"den kendiliğinden düşer (cron yok; sorgu anında).
 */
final readonly class EventSchedule
{
    /** Bitişi girilmemiş etkinliğin varsayılan süresi. */
    public const int OPEN_ENDED_MINUTES = 120;

    public CarbonImmutable $startsAt;

    public ?CarbonImmutable $endsAt;

    public ?CarbonImmutable $registrationOpensAt;

    public ?CarbonImmutable $registrationClosesAt;

    public function __construct(
        DateTimeInterface $startsAt,
        ?DateTimeInterface $endsAt = null,
        ?DateTimeInterface $registrationOpensAt = null,
        ?DateTimeInterface $registrationClosesAt = null,
    ) {
        $this->startsAt = $this->utc($startsAt);
        $this->endsAt = $endsAt instanceof DateTimeInterface ? $this->utc($endsAt) : null;
        $this->registrationOpensAt = $registrationOpensAt instanceof DateTimeInterface ? $this->utc($registrationOpensAt) : null;
        $this->registrationClosesAt = $registrationClosesAt instanceof DateTimeInterface ? $this->utc($registrationClosesAt) : null;
    }

    public function effectiveEndsAt(): CarbonImmutable
    {
        return $this->endsAt ?? $this->startsAt->addMinutes(self::OPEN_ENDED_MINUTES);
    }

    /**
     * Son başvuru anı: girilmişse o, değilse etkinliğin başlangıcı.
     */
    public function effectiveRegistrationClosesAt(): CarbonImmutable
    {
        return $this->registrationClosesAt ?? $this->startsAt;
    }

    public function isOver(DateTimeInterface $now): bool
    {
        return $this->utc($now) >= $this->effectiveEndsAt();
    }

    public function hasStarted(DateTimeInterface $now): bool
    {
        return $this->utc($now) >= $this->startsAt;
    }

    /**
     * Kayıt anında denetlenen kurallar: [alan => Türkçe ileti]. Boş dizi: geçerli.
     *
     * @return array<string, string>
     */
    public function errors(): array
    {
        $errors = [];
        $end = $this->effectiveEndsAt();

        if ($this->endsAt instanceof CarbonImmutable && $this->endsAt <= $this->startsAt) {
            $errors['ends_at'] = 'Bitiş saati başlangıç saatinden sonra olmalıdır.';
        }

        if ($this->registrationOpensAt instanceof CarbonImmutable && $this->registrationOpensAt >= $this->effectiveRegistrationClosesAt()) {
            $errors['registration_opens_at'] = 'Başvuruların açılışı son başvuru tarihinden önce olmalıdır.';
        }

        if ($this->registrationClosesAt instanceof CarbonImmutable && $this->registrationClosesAt > $end) {
            $errors['registration_closes_at'] = 'Son başvuru tarihi etkinliğin bitişinden sonra olamaz.';
        }

        return $errors;
    }

    /**
     * Ziyaretçinin gördüğü durumun değiştiği, $now'dan sonraki anlar (başvurunun açılması/kapanması, başlangıç,
     * bitiş). Tam sayfa önbelleği bu anlarda yenilenir (PageCache::bumpAt), cron gerekmez.
     *
     * @return list<CarbonImmutable> artan sırada, tekrarsız
     */
    public function boundariesAfter(DateTimeInterface $now): array
    {
        $now = $this->utc($now);
        $moments = [];

        foreach ([$this->registrationOpensAt, $this->effectiveRegistrationClosesAt(), $this->startsAt, $this->effectiveEndsAt()] as $moment) {
            if ($moment instanceof CarbonImmutable && $moment > $now) {
                $moments[$moment->getTimestamp()] = $moment;
            }
        }

        ksort($moments);

        return array_values($moments);
    }

    private function utc(DateTimeInterface $moment): CarbonImmutable
    {
        return CarbonImmutable::instance($moment)->utc();
    }
}
