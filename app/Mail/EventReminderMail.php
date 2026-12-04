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
 * Zamanlanmış etkinlik hatırlatma e-postası (#65).
 * Ham zoom.us bağlantısı, Meeting ID ve şifre KESİNLİKLE yer almaz.
 */
final class EventReminderMail extends Mailable implements ShouldQueue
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
            subject: 'Hatırlatma: '.$this->event->title.' Yaklaşıyor – Aykut Tosun',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.etkinlik.hatirlatma',
        );
    }
}
