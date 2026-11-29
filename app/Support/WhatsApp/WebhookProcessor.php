<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\GraphError;
use App\Domain\WhatsApp\StatusUpdate;
use App\Domain\WhatsApp\WebhookPayload;
use App\Models\MessageDelivery;
use App\Models\WebhookEvent;
use Carbon\CarbonImmutable;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * İmzası doğrulanmış webhook gövdesini işler (TG-APP-18; docs/kararlar.md K-D2-06). İmza denetimi
 * App\Http\Middleware\VerifyWhatsAppSignature'dadır ve bu sınıftan ÖNCE çalışır.
 *
 * - İdempotent: her bildirim (wamid, durum, hata kodu) webhook_events'e benzersiz anahtarla yazılır; aynı bildirim
 *   ikinci kez geldiğinde hiçbir şey değişmez.
 * - Sıra dışı bildirim durumu geri götürmez (DeliveryStatus::afterWebhook); eksik zaman damgaları doldurulur.
 * - Eşleştirme wamid ile, yoksa Meta'nın geri gönderdiği biz_opaque_callback_data ("delivery:{id}") ile. Hiçbiri
 *   tutmazsa bildirim "eşleşmedi" olarak saklanır ve wamid kaydedildiğinde reconcile() ile uygulanır (webhook, gönderim
 *   yanıtından önce gelebilir).
 */
final class WebhookProcessor
{
    /**
     * @param  array<mixed>  $payload
     */
    public function process(array $payload): WebhookResult
    {
        $counts = [];

        foreach (WebhookPayload::statuses($payload) as $update) {
            $outcome = $this->handle($update);
            $counts[$outcome] = ($counts[$outcome] ?? 0) + 1;
        }

        return new WebhookResult($counts);
    }

    /**
     * Sonradan kaydedilen wamid için bekleyen (eşleşmemiş) bildirimleri uygular.
     */
    public function reconcile(string $wamid): void
    {
        $pending = WebhookEvent::query()
            ->where('wamid', $wamid)
            ->where('outcome', WebhookEvent::UNMATCHED)
            ->orderBy('id')
            ->get();

        foreach ($pending as $event) {
            $status = DeliveryStatus::fromWebhook($event->status);

            if (! $status instanceof DeliveryStatus) {
                continue;
            }

            $update = new StatusUpdate(
                $event->wamid,
                $event->status,
                $status,
                $event->occurred_at,
                $event->error_code === null ? null : new GraphError($event->error_code),
            );

            $this->applyTo($event, $update);
        }
    }

    private function handle(StatusUpdate $update): string
    {
        try {
            $event = new WebhookEvent;
            $event->forceFill([
                'event_key' => $update->eventKey(),
                'wamid' => $update->wamid,
                'status' => $update->rawStatus,
                'error_code' => $update->error?->code,
                'occurred_at' => $update->occurredAt,
                'outcome' => WebhookEvent::UNMATCHED,
            ])->save();
        } catch (UniqueConstraintViolationException) {
            return 'duplicate';
        }

        if (! $update->status instanceof DeliveryStatus) {
            $event->forceFill(['outcome' => WebhookEvent::IGNORED])->save();

            return WebhookEvent::IGNORED;
        }

        return $this->applyTo($event, $update);
    }

    private function applyTo(WebhookEvent $event, StatusUpdate $update): string
    {
        return DB::transaction(function () use ($event, $update): string {
            $delivery = MessageDelivery::query()->where('wamid', $update->wamid)->lockForUpdate()->first();

            if (! $delivery instanceof MessageDelivery && $update->deliveryId() !== null) {
                $candidate = MessageDelivery::query()->whereKey($update->deliveryId())->lockForUpdate()->first();
                $delivery = $candidate instanceof MessageDelivery && ($candidate->wamid === null || $candidate->wamid === $update->wamid) ? $candidate : null;
            }

            if (! $delivery instanceof MessageDelivery || ! $update->status instanceof DeliveryStatus) {
                return WebhookEvent::UNMATCHED;
            }

            $outcome = $this->transition($delivery, $update->status, $update) ? WebhookEvent::APPLIED : WebhookEvent::STALE;
            $event->forceFill(['message_delivery_id' => $delivery->id, 'outcome' => $outcome])->save();

            return $outcome;
        });
    }

    /**
     * @return bool satır değişti mi
     */
    private function transition(MessageDelivery $delivery, DeliveryStatus $incoming, StatusUpdate $update): bool
    {
        $at = $update->occurredAt ?? CarbonImmutable::now();
        $current = $delivery->status;
        $next = $current->afterWebhook($incoming);

        $delivery->wamid ??= $update->wamid;

        match ($incoming) {
            DeliveryStatus::Sent => $delivery->sent_at ??= $at,
            DeliveryStatus::Delivered => $delivery->delivered_at ??= $at,
            DeliveryStatus::Read => [$delivery->read_at ??= $at, $delivery->delivered_at ??= $at],
            default => null,
        };

        if ($next !== $current) {
            $delivery->status = $next;
            $delivery->claimed_at = null;

            if ($next === DeliveryStatus::Failed) {
                $error = $update->error ?? new GraphError(0, 'İletilemedi');
                $delivery->failed_at = $at;
                $delivery->error_code = $error->code > 0 ? $error->code : null;
                $delivery->error_title = mb_substr($error->reason(), 0, 191);
                $delivery->error_detail = $error->maskedDetail();
            } elseif ($next->isDelivered() || $next === DeliveryStatus::Sent) {
                $delivery->error_code = null;
                $delivery->error_title = null;
                $delivery->error_detail = null;
                $delivery->sent_at ??= $at;
            }
        }

        if (! $delivery->isDirty()) {
            return false;
        }

        $delivery->updated_at = Carbon::now();
        $delivery->save();

        return true;
    }
}
