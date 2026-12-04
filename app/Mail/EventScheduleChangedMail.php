<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Events\CalendarInvite;
use App\Domain\Events\EventTimeLabel;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Yayındaki etkinliğin başlangıç saati değiştiğinde onaylı katılımcılara giden e-posta (#65).
 * Güncel .ics takvim eki içerir; ham zoom.us bağlantısı, Meeting ID ve şifre yer almaz.
 */
final class EventScheduleChangedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public readonly string $eventUrl;

    public readonly string $dateLabel;

    public readonly string $timeLabel;

    public readonly ?string $previousLabel;

    public readonly string $placeLabel;

    public function __construct(
        public readonly Event $event,
        public readonly string $recipientName,
        ?CarbonImmutable $previousStartsAt = null,
    ) {
        $time = $event->timeLabel('Europe/Istanbul');
        $this->eventUrl = url($event->path());
        $this->dateLabel = $time->longDate();
        $this->timeLabel = $time->timeRange();
        $this->placeLabel = $event->placeName();
        $this->previousLabel = $previousStartsAt instanceof CarbonImmutable
            ? (static function (CarbonImmutable $moment): string {
                $prev = new EventTimeLabel($moment, null, 'Europe/Istanbul');

                return $prev->longDate().' · '.$prev->timeRange();
            })($previousStartsAt)
            : null;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Saat Değişikliği: '.$this->event->title.' – Aykut Tosun',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.etkinlik.saat-degisti',
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        $ics = CalendarInvite::build(
            eventId: $this->event->id,
            title: $this->event->title,
            startsAt: $this->event->starts_at,
            endsAt: $this->event->ends_at,
            location: $this->placeLabel,
            pageUrl: $this->eventUrl,
            note: $this->event->joining_note,
        );

        return [
            Attachment::fromData(static fn (): string => $ics, 'etkinlik-'.$this->event->slug.'.ics')
                ->withMime('text/calendar; charset=UTF-8'),
        ];
    }
}
