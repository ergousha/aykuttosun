<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\EventMedium;
use App\Domain\Events\EventStatus;
use App\Domain\Events\EventTimeLabel;
use App\Domain\Events\RegistrationClosure;
use App\Domain\Media\MediaRole;
use App\Models\Event;
use App\Models\Media;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use JsonSerializable;

/**
 * Etkinlik verisinin ziyaretçiye çıkan TEK biçimi (TG-APP-14): HTML görünümleri, JSON, RSS, site haritası ve
 * yapılandırılmış veri yalnızca bu nesneyi kullanır. Alanlar bir izin listesiyle tek tek kopyalanır; özel katılım
 * bilgileri (Event::PRIVATE_ATTRIBUTES) bu sınıfta hiç anılmaz, bu yüzden yanlışlıkla da dışarı çıkamaz. Mimari test
 * (tests/Arch/EventPrivacyTest.php) bu dosyanın ve ziyaretçi kodunun o alanlara dokunmadığını denetler.
 *
 *   $views = $events->map(fn (Event $e) => EventPublicView::fromModel($e));   // ->with(['talkSeries', 'media.variants'])
 *   $view->closure?->message()   // "Kontenjan dolmuştur." …
 */
final readonly class EventPublicView implements JsonSerializable
{
    /**
     * @param  list<array<string, mixed>>  $description  içerik blokları (BlockRenderer ile çizilir)
     * @param  array{title: string, path: string}|null  $talkSeries  yalnızca serisi görünürse
     */
    public function __construct(
        public int $id,
        public string $slug,
        public string $path,
        public string $title,
        public ?string $summary,
        public array $description,
        public EventMedium $medium,
        public string $place,
        public ?string $publicUrl,
        public CarbonImmutable $startsAt,
        public ?CarbonImmutable $endsAt,
        public EventTimeLabel $time,
        public EventStatus $status,
        public bool $cancelled,
        public ?string $cancellationNote,
        public bool $registrationRequired,
        public bool $registrationOpen,
        public ?RegistrationClosure $closure,
        public ?CarbonImmutable $registrationClosesAt,
        public bool $noteRequired,
        public bool $offersContinuation,
        public ?array $talkSeries,
        public ?Media $cover,
    ) {}

    public static function fromModel(Event $event, ?DateTimeInterface $now = null): self
    {
        $availability = $event->availability($now);
        $required = $availability->requiresRegistration();
        $series = $event->talkSeries;
        $cover = $event->firstMedia(MediaRole::Cover);
        $description = is_array($event->description) ? array_values($event->description) : [];

        return new self(
            id: $event->id,
            slug: $event->slug,
            path: $event->path(),
            title: $event->title,
            summary: $event->summary,
            description: $description,
            medium: $event->medium,
            place: $event->placeName(),
            publicUrl: $event->medium->allowsPublicUrl() ? $event->public_url : null,
            startsAt: $event->starts_at,
            endsAt: $event->ends_at,
            time: $event->timeLabel(),
            status: $availability->status(),
            cancelled: $event->isCancelled(),
            cancellationNote: $event->isCancelled() ? $event->cancellation_note : null,
            registrationRequired: $required,
            registrationOpen: $availability->isRegistrationOpen(),
            closure: $availability->closure(),
            registrationClosesAt: $required ? $event->eventSchedule()->effectiveRegistrationClosesAt() : null,
            noteRequired: $required && $event->note_required,
            offersContinuation: $required && $event->offers_continuation,
            talkSeries: $series !== null && $series->isVisible() ? ['title' => $series->title, 'path' => $series->path()] : null,
            cover: $cover,
        );
    }

    /**
     * JSON biçimi (anlar ISO 8601, UTC).
     *
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'slug' => $this->slug,
            'path' => $this->path,
            'title' => $this->title,
            'summary' => $this->summary,
            'medium' => $this->medium->value,
            'place' => $this->place,
            'public_url' => $this->publicUrl,
            'starts_at' => $this->startsAt->toIso8601ZuluString(),
            'ends_at' => $this->endsAt?->toIso8601ZuluString(),
            'status' => $this->status->value,
            'status_label' => $this->status->getLabel(),
            'cancelled' => $this->cancelled,
            'cancellation_note' => $this->cancellationNote,
            'registration' => [
                'required' => $this->registrationRequired,
                'open' => $this->registrationOpen,
                'closed_reason' => $this->closure?->value,
                'closed_message' => $this->closure === RegistrationClosure::NotRequired ? null : $this->closure?->message(),
                'closes_at' => $this->registrationClosesAt?->toIso8601ZuluString(),
                'note_required' => $this->noteRequired,
                'offers_continuation' => $this->offersContinuation,
            ],
            'talk_series' => $this->talkSeries,
            'cover_url' => $this->cover?->url(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function jsonSerialize(): array
    {
        return $this->toArray();
    }
}
