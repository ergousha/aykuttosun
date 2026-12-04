<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Event;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * Etkinlik iptal edildiğinde onaylı katılımcılara giden e-posta (#65).
 */
final class EventCancelledMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public readonly string $dateLabel;

    public readonly string $timeLabel;

    public readonly ?string $cancellationNote;

    public readonly string $eventsUrl;

    public function __construct(
        public readonly Event $event,
        public readonly string $recipientName,
    ) {
        $time = $event->timeLabel('Europe/Istanbul');
        $this->dateLabel = $time->longDate();
        $this->timeLabel = $time->timeRange();
        $this->cancellationNote = $event->cancellation_note;
        $this->eventsUrl = url('/etkinlikler/tevhidhane');
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Etkinlik İptal Edildi: '.$this->event->title.' – Aykut Tosun',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.etkinlik.iptal',
        );
    }
}
