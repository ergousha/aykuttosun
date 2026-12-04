<?php

declare(strict_types=1);

namespace App\Support\Zoom;

use App\Domain\Events\EventMedium;
use App\Domain\Events\EventSchedule;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Zoom\ZoomJoinWindow;
use App\Models\Event;
use App\Models\EventJoinPass;
use App\Models\EventRegistration;
use App\Support\Events\EventPublicView;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Tevhidhâne listesi, detay ve /hesabim ekranları için "Katıl" düğmesi durum sunucusu (#66).
 *
 * Üç şablondaki yinelenen pencere hesaplamasını tek yerde toplar, şablon içindeki `Carbon::now()` çağrılarını
 * kaldırır ve kilitli (`LOCKED`) / iptal edilmiş (`REVOKED`) geçiş haklarında yanıltıcı "Katıl" butonu göstermez.
 */
final readonly class JoinButtonState
{
    public const string NONE = 'none';

    public const string EARLY = 'early';

    public const string OPEN = 'open';

    public const string LOCKED = 'locked';

    public const string REVOKED = 'revoked';

    public function __construct(
        public string $status,
        public int $windowMinutes,
        public ?CarbonImmutable $opensAt = null,
        public ?string $joinPath = null,
    ) {}

    public static function forPublicView(
        EventPublicView $event,
        ?EventRegistration $registration,
        int $windowMinutes,
        DateTimeInterface $now,
    ): self {
        return self::resolve(
            medium: $event->medium,
            cancelled: $event->cancelled,
            schedule: new EventSchedule($event->startsAt, $event->endsAt),
            path: $event->path,
            registration: $registration,
            windowMinutes: $windowMinutes,
            now: $now,
        );
    }

    public static function forEventModel(
        ?Event $event,
        bool $eventVisible,
        EventRegistration $registration,
        int $windowMinutes,
        DateTimeInterface $now,
    ): self {
        if (! $event instanceof Event || ! $eventVisible) {
            return new self(self::NONE, $windowMinutes);
        }

        return self::resolve(
            medium: $event->medium,
            cancelled: $event->isCancelled(),
            schedule: $event->eventSchedule(),
            path: $event->path(),
            registration: $registration,
            windowMinutes: $windowMinutes,
            now: $now,
        );
    }

    public function isOpen(): bool
    {
        return $this->status === self::OPEN && $this->joinPath !== null;
    }

    public function isEarly(): bool
    {
        return $this->status === self::EARLY && $this->opensAt instanceof CarbonImmutable;
    }

    public function isLocked(): bool
    {
        return $this->status === self::LOCKED;
    }

    public function isRevoked(): bool
    {
        return $this->status === self::REVOKED;
    }

    public function earlyMessage(): string
    {
        return "Katıl butonu etkinlikten {$this->windowMinutes} dakika önce açılacaktır";
    }

    private static function resolve(
        EventMedium $medium,
        bool $cancelled,
        EventSchedule $schedule,
        string $path,
        ?EventRegistration $registration,
        int $windowMinutes,
        DateTimeInterface $now,
    ): self {
        if (! $registration instanceof EventRegistration
            || $registration->status !== RegistrationStatus::Approved
            || $medium !== EventMedium::Zoom) {
            return new self(self::NONE, $windowMinutes);
        }

        $windowState = ZoomJoinWindow::state($schedule, $cancelled, $windowMinutes, $now);

        if ($windowState === ZoomJoinWindow::STATE_CANCELLED || $windowState === ZoomJoinWindow::STATE_ENDED) {
            return new self(self::NONE, $windowMinutes);
        }

        $opensAt = ZoomJoinWindow::opensAt($schedule, $windowMinutes);
        $pass = $registration->joinPass;

        if ($pass instanceof EventJoinPass) {
            if ($pass->isRevoked()) {
                return new self(self::REVOKED, $windowMinutes, $opensAt);
            }

            if ($pass->isLocked()) {
                return new self(self::LOCKED, $windowMinutes, $opensAt);
            }
        }

        if ($windowState === ZoomJoinWindow::STATE_EARLY) {
            return new self(self::EARLY, $windowMinutes, $opensAt);
        }

        return new self(self::OPEN, $windowMinutes, $opensAt, $path.'/katil');
    }
}
