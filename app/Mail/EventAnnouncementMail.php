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
 * Panelden "Onaylılara Duyuru Gönder" aksiyonuyla gönderilen özel etkinlik duyuru e-postası (#65).
 */
final class EventAnnouncementMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public readonly string $eventUrl;

    public readonly string $dateLabel;

    public readonly string $timeLabel;

    /** @var list<string> */
    public readonly array $paragraphs;

    public function __construct(
        public readonly Event $event,
        public readonly string $recipientName,
        public readonly string $announcementSubject,
        public readonly string $announcementBody,
    ) {
        $time = $event->timeLabel('Europe/Istanbul');
        $this->eventUrl = url($event->path());
        $this->dateLabel = $time->longDate();
        $this->timeLabel = $time->timeRange();

        $normalized = str_replace(["\r\n", "\r"], "\n", trim($announcementBody));
        $parts = preg_split('/\n{2,}/', $normalized) ?: [];
        $this->paragraphs = array_values(array_filter(array_map(trim(...), $parts), static fn (string $line): bool => $line !== ''));
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->announcementSubject.' – Aykut Tosun',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.etkinlik.duyuru',
        );
    }
}
