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
 * Moderatör "Giriş Hakkını Sıfırla" işlemi sonrası isteğe bağlı bilgilendirme e-postası (#67).
 * Yalnızca etkinlik zamanı ve /etkinlikler/tevhidhane/{slug} sayfası bağlantısını içerir;
 * ham toplantı adresi, Meeting ID veya şifre KESİNLİKLE yer almaz (TG-APP-14).
 */
final class JoinPassResetMail extends Mailable implements ShouldQueue
{
    use Queueable;
    use SerializesModels;

    public readonly string $eventUrl;

    public readonly string $dateLabel;

    public readonly string $timeLabel;

    public function __construct(
        public readonly Event $event,
        public readonly string $recipientName,
    ) {
        $time = $event->timeLabel('Europe/Istanbul');
        $this->eventUrl = url($event->path());
        $this->dateLabel = $time->longDate();
        $this->timeLabel = $time->timeRange();
    }

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Oda Giriş Hakkınız Yenilendi: '.$this->event->title.' – Aykut Tosun',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.etkinlik.giris-sifirlandi',
        );
    }
}
