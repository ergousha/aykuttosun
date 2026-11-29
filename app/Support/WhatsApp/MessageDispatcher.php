<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Domain\Events\MessagingBlock;
use App\Domain\Events\PhoneMasker;
use App\Domain\Events\RegistrationStatus;
use App\Domain\Events\ZoomAccess;
use App\Domain\WhatsApp\DeliveryKey;
use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\SendAudience;
use App\Domain\WhatsApp\SendStatus;
use App\Domain\WhatsApp\SendTiming;
use App\Domain\WhatsApp\SkipReason;
use App\Exceptions\SendingBlocked;
use App\Jobs\SendWhatsAppMessage;
use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\MessageDelivery;
use App\Models\MessageSend;
use App\Models\MessageTemplate;
use App\Models\User;
use App\Support\Events\MessagingGate;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;

/**
 * Gönderim emirlerini açar ve alıcı başına kuyruk işine çevirir (TG-APP-17, İG §4.7.4; docs/kararlar.md K-D2-04).
 *
 *   $dispatcher->sendNow($event, $template, SendAudience::Approved, by: $user);          // Tüm onaylılara gönder
 *   $dispatcher->sendNow($event, $template, SendAudience::Unsent);                       // Gönderilmeyenlere gönder
 *   $dispatcher->sendNow($event, $template, SendAudience::Selected, [$id], resend: true); // Yeniden gönder
 *   $dispatcher->schedule($event, $template, offsetMinutes: 60);                         // dersten 1 saat önce
 *
 * Kurallar:
 * - Alıcılar gönderim ANINDA etkinliğin onaylı başvurularıdır; her biri MessagingGate'ten geçer (rıza, engel,
 *   anonim; TG-SEC-14). Engellenen kişi atlanır ve nedeni emrin özetine yazılır.
 * - Mükerrerlik (TG-DB-08): bu türden mesajı almış (son denemesi bekliyor değil) kişi yeniden gönderim istenmedikçe
 *   atlanır; satır (başvuru, tür, deneme grubu) benzersiz indeksiyle açılır, yarışta ikinci satır açılamaz. Son denemesi
 *   hâlâ "Sırada" olan kişiye yeniden gönderimde de yeni grup açılmaz (K-DD-02).
 * - Her alıcı ayrı bir kuyruk işidir (App\Jobs\SendWhatsAppMessage); iş gönderimden hemen önce bütün denetimleri
 *   yeniden yapar.
 */
final readonly class MessageDispatcher
{
    public function __construct(
        private MessagingGate $gate,
        private WhatsAppConfig $config,
    ) {}

    /**
     * Gönderimin başlatılamamasının nedeni (Türkçe) veya null.
     */
    public function problem(Event $event, MessageTemplate $template, ?DateTimeInterface $now = null): ?string
    {
        if (! $template->is_active) {
            return 'Şablon kullanımda değil.';
        }

        if ($event->trashed()) {
            return 'Etkinlik çöp kutusunda.';
        }

        if ($event->isCancelled() && ! $template->type->allowedForCancelledEvent()) {
            return 'Etkinlik iptal edildi; yalnızca iptal bildirimi gönderilebilir.';
        }

        if ($event->eventSchedule()->isOver($now ?? Carbon::now()) && ! $template->type->allowedForCancelledEvent()) {
            return 'Etkinlik sona erdi.';
        }

        if ($template->type->requiresJoinDetails() && ! $event->zoomAccess() instanceof ZoomAccess) {
            return 'Etkinlikte Zoom bağlantısı tanımlı değil.';
        }

        return null;
    }

    /**
     * Hemen gönder: emri açar ve alıcıları kuyruğa verir.
     *
     * @param  list<int>  $registrationIds  yalnızca SendAudience::Selected için
     *
     * @throws SendingBlocked
     */
    public function sendNow(Event $event, MessageTemplate $template, SendAudience $audience, array $registrationIds = [], bool $resend = false, ?User $by = null): MessageSend
    {
        $blocked = $this->config->sendingBlockedReason() ?? $this->problem($event, $template);

        if ($blocked !== null) {
            throw new SendingBlocked($blocked);
        }

        $send = $this->createSend($event, $template, $audience, $registrationIds, $resend, null, null, $by);
        $this->dispatch($send);

        return $send->refresh();
    }

    /**
     * Zamanlanmış gönderim: belirli bir an ($at) veya etkinlik başlangıcından $offsetMinutes dakika önce (başlangıç
     * değişirse an da kayar). Gönderim kapalıyken de zamanlanabilir; an geldiğinde açık değilse emir bekler.
     *
     * @param  list<int>  $registrationIds
     *
     * @throws SendingBlocked
     */
    public function schedule(
        Event $event,
        MessageTemplate $template,
        ?DateTimeInterface $at = null,
        ?int $offsetMinutes = null,
        SendAudience $audience = SendAudience::Approved,
        array $registrationIds = [],
        bool $resend = false,
        ?User $by = null,
    ): MessageSend {
        $problem = $this->problem($event, $template);

        if ($offsetMinutes !== null) {
            $problem ??= SendTiming::offsetProblem($offsetMinutes);
            $at = SendTiming::beforeStart($event->starts_at, $offsetMinutes);
        }

        if (! $at instanceof DateTimeInterface) {
            throw new SendingBlocked($problem ?? 'Gönderim anını seçin.');
        }

        $problem ??= SendTiming::problem($at, Carbon::now());

        if ($problem !== null) {
            throw new SendingBlocked($problem);
        }

        return $this->createSend($event, $template, $audience, $registrationIds, $resend, CarbonImmutable::instance($at), $offsetMinutes, $by);
    }

    public function cancel(MessageSend $send, string $reason = 'Editör iptal etti.'): bool
    {
        $updated = MessageSend::query()
            ->whereKey($send->id)
            ->where('status', SendStatus::Scheduled->value)
            ->update([
                'status' => SendStatus::Cancelled->value,
                'cancelled_at' => Carbon::now(),
                'cancel_reason' => mb_substr($reason, 0, 300),
                'updated_at' => Carbon::now(),
            ]);

        $send->refresh();

        return $updated === 1;
    }

    /**
     * Emri kuyruğa verir (bir kez: durum "Zamanlandı"dan atomik olarak alınır). Etkinlik/şablon artık uygun değilse
     * emir iptal edilir.
     */
    public function dispatch(MessageSend $send): DispatchReport
    {
        $now = CarbonImmutable::now();
        $claimed = MessageSend::query()
            ->whereKey($send->id)
            ->where('status', SendStatus::Scheduled->value)
            ->update(['status' => SendStatus::Dispatched->value, 'dispatched_at' => $now, 'updated_at' => $now]);

        if ($claimed !== 1) {
            return new DispatchReport(0, []);
        }

        $send->refresh();
        $event = $send->event;
        $template = $send->template;
        $problem = $template === null ? 'Şablon silindi.' : $this->problem($event, $template, $now);

        if ($problem !== null || $template === null) {
            $this->markCancelled($send, $problem ?? 'Şablon silindi.');

            return new DispatchReport(0, []);
        }

        $report = $this->queueRecipients($send, $event, $template, $now);

        MessageSend::query()->whereKey($send->id)->update([
            'queued_count' => $report->queued,
            'skipped_count' => $report->skippedTotal(),
            'skipped_reasons' => json_encode($report->skipped, JSON_THROW_ON_ERROR),
        ]);

        return $report;
    }

    /**
     * @param  list<int>  $registrationIds
     */
    private function createSend(
        Event $event,
        MessageTemplate $template,
        SendAudience $audience,
        array $registrationIds,
        bool $resend,
        ?CarbonImmutable $at,
        ?int $offsetMinutes,
        ?User $by,
    ): MessageSend {
        return MessageSend::query()->create([
            'event_id' => $event->id,
            'message_template_id' => $template->id,
            'template_type' => $template->type,
            'audience' => $audience,
            'registration_ids' => $audience === SendAudience::Selected ? array_values(array_unique(array_map(intval(...), $registrationIds))) : null,
            'resend' => $resend,
            'offset_minutes' => $offsetMinutes,
            'scheduled_for' => $at,
            'status' => SendStatus::Scheduled,
            'created_by' => $by?->id,
        ]);
    }

    private function queueRecipients(MessageSend $send, Event $event, MessageTemplate $template, CarbonImmutable $now): DispatchReport
    {
        $skipped = [];
        $skip = static function (SkipReason $reason) use (&$skipped): void {
            $skipped[$reason->value] = ($skipped[$reason->value] ?? 0) + 1;
        };

        $query = EventRegistration::query()->where('event_id', $event->id)->orderBy('id');

        if ($send->audience === SendAudience::Selected) {
            $query->whereIn('id', $send->registration_ids ?? []);
        } else {
            $query->approved();
        }

        $registrations = $query->get();
        $latest = $this->latestDeliveries(array_values(array_map(intval(...), $registrations->modelKeys())), $send);
        $blocks = $this->gate->reasonsFor($registrations);
        $queued = 0;

        foreach ($registrations as $registration) {
            if ($registration->status !== RegistrationStatus::Approved) {
                $skip(SkipReason::NotApproved);

                continue;
            }

            $block = $blocks[$registration->id] ?? null;

            if ($block instanceof MessagingBlock) {
                $skip(SkipReason::fromBlock($block));

                continue;
            }

            $previous = $latest[$registration->id] ?? null;
            $result = $this->queueOne($send, $template, $registration, $previous, $now);

            if ($result instanceof SkipReason) {
                $skip($result);
            } elseif ($result) {
                $queued++;
            }
        }

        return new DispatchReport($queued, $skipped);
    }

    /**
     * @return SkipReason|bool atlandıysa neden; true kuyruğa alındı; false kapsam dışı (sayılmaz)
     */
    private function queueOne(MessageSend $send, MessageTemplate $template, EventRegistration $registration, ?MessageDelivery $previous, CarbonImmutable $now): SkipReason|bool
    {
        $newAttempt = $send->audience->opensNewAttempt($send->resend);

        // "İletilemeyenlere yeniden gönder": yalnızca son denemesi hatalı olanlar; diğer onaylılar kapsam dışıdır.
        if ($send->audience === SendAudience::Failed && $previous?->status !== DeliveryStatus::Failed) {
            return false;
        }

        // Yeni deneme, önceki deneme sürerken açılmaz (K-DD-02): "Sırada" satır (kuyrukta, Meta'ya istek sürerken
        // veya hız sınırı hatasından sonra yeniden denenmeyi beklerken) kendi işiyle gönderilecektir; ikinci grup
        // açılsaydı kişiye aynı mesaj iki kez giderdi (benzersiz indeks yeni grubu engellemez, TG-DB-08).
        if ($newAttempt && $previous?->status === DeliveryStatus::Queued) {
            return SkipReason::InProgress;
        }

        // Daha önce kuyruğa verilmemiş (gönderim kapalıyken bekleyen) deneme aynı satırla yeniden kuyruğa alınır;
        // yeniden gönderim istense de bekleyen satır için yeni grup açılmaz (K-DD-02).
        if ($previous instanceof MessageDelivery && (! $newAttempt || $previous->status === DeliveryStatus::Pending)) {
            if ($previous->status === DeliveryStatus::Failed) {
                return SkipReason::PreviouslyFailed;
            }

            if ($previous->status !== DeliveryStatus::Pending) {
                return SkipReason::AlreadySent;
            }

            $requeued = MessageDelivery::query()
                ->whereKey($previous->id)
                ->where('status', DeliveryStatus::Pending->value)
                ->update([
                    'status' => DeliveryStatus::Queued->value,
                    'message_send_id' => $send->id,
                    'message_template_id' => $template->id,
                    'queued_at' => $now,
                    'error_title' => null,
                    'error_detail' => null,
                    'error_code' => null,
                    'updated_at' => $now,
                ]);

            if ($requeued !== 1) {
                return SkipReason::AlreadySent;
            }

            SendWhatsAppMessage::dispatch($previous->id);

            return true;
        }

        $key = DeliveryKey::after($registration->id, $send->template_type, $newAttempt ? $previous?->attempt_group : null);

        $delivery = new MessageDelivery;
        $delivery->forceFill([
            ...$key->toArray(),
            'event_id' => $send->event_id,
            'message_send_id' => $send->id,
            'message_template_id' => $template->id,
            'status' => DeliveryStatus::Queued,
            'recipient_masked' => PhoneMasker::mask((string) $registration->phone_e164),
            'queued_at' => $now,
            'requested_by' => $send->created_by,
        ]);

        try {
            $delivery->save();
        } catch (UniqueConstraintViolationException) {
            // Aynı anahtarla eşzamanlı başka bir gönderim satırı açtı (TG-DB-08).
            return SkipReason::AlreadySent;
        }

        SendWhatsAppMessage::dispatch($delivery->id);

        return true;
    }

    /**
     * @param  list<int>  $registrationIds
     * @return array<int, MessageDelivery> başvuru → bu türdeki son deneme
     */
    private function latestDeliveries(array $registrationIds, MessageSend $send): array
    {
        if ($registrationIds === []) {
            return [];
        }

        $latest = [];

        $deliveries = MessageDelivery::query()
            ->whereIn('event_registration_id', $registrationIds)
            ->where('template_type', $send->template_type->value)
            ->orderBy('attempt_group')
            ->get();

        foreach ($deliveries as $delivery) {
            $latest[$delivery->event_registration_id] = $delivery;
        }

        return $latest;
    }

    private function markCancelled(MessageSend $send, string $reason): void
    {
        MessageSend::query()->whereKey($send->id)->update([
            'status' => SendStatus::Cancelled->value,
            'cancelled_at' => Carbon::now(),
            'cancel_reason' => mb_substr($reason, 0, 300),
        ]);
    }
}
