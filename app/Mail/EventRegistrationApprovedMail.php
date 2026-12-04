<?php

declare(strict_types=1);

namespace App\Mail;

use App\Domain\Events\CalendarInvite;
use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Başvuru onayı ve katılım bilgilendirme e-postası (#65).
 * Tarih/saat (Europe/Istanbul), joining_note, /etkinlikler/tevhidhane/{slug} bağlantısı ve .ics takvim eki içerir.
 * Ham zoom.us bağlantısı, Meeting ID ve şifre KESİNLİKLE yer almaz.
 */
final class EventRegistrationApprovedMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public readonly string $eventUrl;

    public readonly string $dateLabel;

    public readonly string $timeLabel;

    public readonly string $placeLabel;

    public readonly ?string $joiningNote;

    public function __construct(
        public readonly Event $event,
        public readonly string $recipientName,
        public readonly bool $attachCalendar = true,
    ) {
        $time = $event->timeLabel('Europe/Istanbul');
        $this->eventUrl = url($event->path());
        $this->dateLabel = $time->longDate();
        $this->timeLabel = $time->timeRange();
        $this->placeLabel = $event->placeName();
        $this->joiningNote = $event->joining_note;
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Başvurunuz Onaylandı: '.$this->event->title.' – Aykut Tosun',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.etkinlik.onaylandi',
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        if (! $this->attachCalendar) {
            return [];
        }

        $ics = CalendarInvite::build(
            eventId: $this->event->id,
            title: $this->event->title,
            startsAt: $this->event->starts_at,
            endsAt: $this->event->ends_at,
            location: $this->placeLabel,
            pageUrl: $this->eventUrl,
            note: $this->joiningNote,
        );

        return [
            Attachment::fromData(static fn (): string => $ics, 'etkinlik-'.$this->event->slug.'.ics')
                ->withMime('text/calendar; charset=UTF-8'),
        ];
    }
}
