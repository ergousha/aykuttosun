<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Events\EmailDeliveryStatus;
use App\Domain\Events\EmailDeliveryType;
use App\Domain\Events\EmailErrorSummary;
use App\Mail\EventAnnouncementMail;
use App\Mail\EventCancelledMail;
use App\Mail\EventRegistrationApprovedMail;
use App\Mail\EventReminderMail;
use App\Mail\EventScheduleChangedMail;
use App\Models\EmailDelivery;
use App\Models\Event;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Mail\Mailer;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Throwable;

/**
 * Kuyruklu etkinlik e-postası gönderim işi (#65, TG-ARC-02).
 * Gönderim durumunu email_deliveries tablosunda (queued → sent | failed) günceller.
 */
#[Backoff(60)]
#[Tries(3)]
final class SendEventEmail implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly int $deliveryId,
        public readonly ?string $previousStartsAtIso = null,
    ) {}

    public function handle(Mailer $mailer): void
    {
        $delivery = EmailDelivery::query()
            ->with(['event', 'registration', 'member'])
            ->find($this->deliveryId);

        if (! $delivery instanceof EmailDelivery || $delivery->status === EmailDeliveryStatus::Sent) {
            return;
        }

        $event = $delivery->event;
        $recipientEmail = $delivery->recipientEmail();

        if (! $event instanceof Event || $recipientEmail === null) {
            $this->markFailed($delivery, 'Geçerli alıcı e-posta adresi bulunamadı.');

            return;
        }

        $mailable = $this->mailableFor($delivery, $event);

        if (! $mailable instanceof Mailable) {
            $this->markFailed($delivery, 'Bu gönderim türü için e-posta şablonu tanımlı değil.');

            return;
        }

        try {
            $mailer->to($recipientEmail)->sendNow($mailable);
        } catch (Throwable $exception) {
            $this->markFailed($delivery, EmailErrorSummary::fromThrowable($exception));

            throw $exception;
        }

        $delivery->forceFill([
            'status' => EmailDeliveryStatus::Sent,
            'error_summary' => null,
            'sent_at' => CarbonImmutable::now(),
        ])->save();
    }

    public function failed(Throwable $exception): void
    {
        $delivery = EmailDelivery::query()->find($this->deliveryId);

        if ($delivery instanceof EmailDelivery && $delivery->status !== EmailDeliveryStatus::Sent) {
            $this->markFailed($delivery, EmailErrorSummary::fromThrowable($exception));
        }
    }

    private function mailableFor(EmailDelivery $delivery, Event $event): ?Mailable
    {
        $name = $delivery->recipientName();

        return match ($delivery->type) {
            EmailDeliveryType::Approval => new EventRegistrationApprovedMail($event, $name),
            EmailDeliveryType::Reminder => new EventReminderMail($event, $name),
            EmailDeliveryType::ScheduleChange => new EventScheduleChangedMail(
                $event,
                $name,
                $this->previousStartsAtIso !== null ? CarbonImmutable::parse($this->previousStartsAtIso) : null,
            ),
            EmailDeliveryType::Cancellation => new EventCancelledMail($event, $name),
            EmailDeliveryType::Announcement => new EventAnnouncementMail(
                $event,
                $name,
                (string) ($delivery->subject ?? $event->title),
                (string) ($delivery->body ?? ''),
            ),
            EmailDeliveryType::JoinReset => null,
        };
    }

    private function markFailed(EmailDelivery $delivery, string $summary): void
    {
        $delivery->forceFill([
            'status' => EmailDeliveryStatus::Failed,
            'error_summary' => EmailErrorSummary::sanitize($summary),
        ])->save();
    }
}
