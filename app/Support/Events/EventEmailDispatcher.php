<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Events\EmailDeliveryStatus;
use App\Domain\Events\EmailDeliveryType;
use App\Jobs\SendEventEmail;
use App\Models\BlockedEmail;
use App\Models\EmailDelivery;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use Carbon\CarbonImmutable;
use Closure;

/**
 * Hibrit etkinlik e-posta gönderim yöneticisi (#65):
 * - Onay, hatırlatma, saat değişikliği, iptal ve panel duyuru e-postalarını email_deliveries kaydıyla kuyruğa alır.
 * - Satır bazlı yeniden gönderme ve "Gönderilmeyenlere Onay E-postası Gönder" akışlarını yürütür.
 */
final class EventEmailDispatcher
{
    private static int $suppressDepth = 0;

    /**
     * Test tohumları veya veri aktarımlarında otomatik e-posta kuyruklamayı geçici olarak bastırır.
     *
     * @template TReturn
     *
     * @param  Closure(): TReturn  $callback
     * @return TReturn
     */
    public static function withoutAutoDispatch(Closure $callback): mixed
    {
        self::$suppressDepth++;

        try {
            return $callback();
        } finally {
            self::$suppressDepth--;
        }
    }

    public function queueApprovalIfAuto(EventRegistration $registration): ?EmailDelivery
    {
        if (self::$suppressDepth > 0) {
            return null;
        }

        return $this->queueApproval($registration);
    }

    public function queueScheduleChangeIfAuto(Event $event, ?CarbonImmutable $previousStartsAt = null): int
    {
        if (self::$suppressDepth > 0) {
            return 0;
        }

        return $this->queueScheduleChange($event, $previousStartsAt);
    }

    public function queueCancellationIfAuto(Event $event): int
    {
        if (self::$suppressDepth > 0) {
            return 0;
        }

        return $this->queueCancellation($event);
    }

    public function queueApproval(EventRegistration $registration): ?EmailDelivery
    {
        if (! $this->isDeliverable($registration)) {
            return null;
        }

        return $this->enqueue($registration, EmailDeliveryType::Approval);
    }

    public function queueJoinReset(EventRegistration $registration): ?EmailDelivery
    {
        if (! $this->isDeliverable($registration)) {
            return null;
        }

        return $this->enqueue($registration, EmailDeliveryType::JoinReset);
    }

    /**
     * Onaylı olup henüz onay e-postası gönderilmemiş (queued veya sent kaydı olmayan) tüm katılımcılara onay e-postası kuyruğa alır.
     */
    public function queueMissingApprovals(Event $event): int
    {
        $sentIds = EmailDelivery::query()
            ->where('event_id', $event->id)
            ->where('type', EmailDeliveryType::Approval->value)
            ->whereIn('status', [EmailDeliveryStatus::Queued->value, EmailDeliveryStatus::Sent->value])
            ->whereNotNull('event_registration_id')
            ->pluck('event_registration_id')
            ->map(static fn (mixed $id): int => (int) $id)
            ->all();

        $registrations = $event->registrations()
            ->with('member')
            ->approved()
            ->whereNull('anonymized_at')
            ->when($sentIds !== [], static fn ($query) => $query->whereNotIn('id', $sentIds))
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        $count = 0;

        foreach ($registrations as $registration) {
            if ($this->queueApproval($registration) instanceof EmailDelivery) {
                $count++;
            }
        }

        return $count;
    }

    public function queueReminder(EventRegistration $registration): ?EmailDelivery
    {
        if (! $this->isDeliverable($registration)) {
            return null;
        }

        $alreadyExists = EmailDelivery::query()
            ->where('event_registration_id', $registration->id)
            ->where('type', EmailDeliveryType::Reminder->value)
            ->whereIn('status', [EmailDeliveryStatus::Queued->value, EmailDeliveryStatus::Sent->value])
            ->exists();

        if ($alreadyExists) {
            return null;
        }

        return $this->enqueue($registration, EmailDeliveryType::Reminder);
    }

    public function queueScheduleChange(Event $event, ?CarbonImmutable $previousStartsAt = null): int
    {
        $registrations = $event->registrations()
            ->with('member')
            ->approved()
            ->whereNull('anonymized_at')
            ->orderBy('id')
            ->get();

        $count = 0;
        $previousIso = $previousStartsAt?->utc()->toIso8601String();

        foreach ($registrations as $registration) {
            if (! $this->isDeliverable($registration)) {
                continue;
            }

            $this->enqueue($registration, EmailDeliveryType::ScheduleChange, previousStartsAtIso: $previousIso);
            $count++;
        }

        return $count;
    }

    public function queueCancellation(Event $event): int
    {
        $registrations = $event->registrations()
            ->with('member')
            ->approved()
            ->whereNull('anonymized_at')
            ->orderBy('id')
            ->get();

        $count = 0;

        foreach ($registrations as $registration) {
            if (! $this->isDeliverable($registration)) {
                continue;
            }

            $this->enqueue($registration, EmailDeliveryType::Cancellation);
            $count++;
        }

        return $count;
    }

    public function queueAnnouncement(Event $event, string $subject, string $body): int
    {
        $cleanSubject = trim($subject);
        $cleanBody = trim($body);

        if ($cleanSubject === '' || $cleanBody === '') {
            return 0;
        }

        $registrations = $event->registrations()
            ->with('member')
            ->approved()
            ->whereNull('anonymized_at')
            ->orderBy('id')
            ->get();

        $count = 0;

        foreach ($registrations as $registration) {
            if (! $this->isDeliverable($registration)) {
                continue;
            }

            $this->enqueue(
                $registration,
                EmailDeliveryType::Announcement,
                subject: $cleanSubject,
                body: $cleanBody,
            );
            $count++;
        }

        return $count;
    }

    public function resend(EmailDelivery $delivery): EmailDelivery
    {
        $delivery->forceFill([
            'status' => EmailDeliveryStatus::Queued,
            'error_summary' => null,
            'sent_at' => null,
        ])->save();

        SendEventEmail::dispatch($delivery->id);

        return $delivery->refresh();
    }

    private function enqueue(
        EventRegistration $registration,
        EmailDeliveryType $type,
        ?string $subject = null,
        ?string $body = null,
        ?string $previousStartsAtIso = null,
    ): EmailDelivery {
        $delivery = EmailDelivery::query()->create([
            'event_id' => $registration->event_id,
            'event_registration_id' => $registration->id,
            'member_id' => $registration->member_id,
            'type' => $type,
            'status' => EmailDeliveryStatus::Queued,
            'subject' => $subject,
            'body' => $body,
        ]);

        SendEventEmail::dispatch($delivery->id, $previousStartsAtIso);

        return $delivery;
    }

    private function isDeliverable(EventRegistration $registration): bool
    {
        if ($registration->isAnonymized()) {
            return false;
        }

        $member = $registration->member;

        if ($member instanceof Member) {
            return $member->canSignIn() && ! BlockedEmail::isBlocked($member->email);
        }

        return is_string($registration->email)
            && $registration->email !== ''
            && ! BlockedEmail::isBlocked($registration->email);
    }
}
