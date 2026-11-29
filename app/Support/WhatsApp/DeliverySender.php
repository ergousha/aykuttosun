<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Domain\Events\MessagingBlock;
use App\Domain\Events\PhoneNumber;
use App\Domain\Events\RegistrationStatus;
use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\GraphError;
use App\Domain\WhatsApp\InvalidTemplate;
use App\Domain\WhatsApp\StatusUpdate;
use App\Models\MessageDelivery;
use App\Support\Events\MessagingGate;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Tek bir mesajın gönderimi (App\Jobs\SendWhatsAppMessage'ın gövdesi; TG-APP-17; docs/kararlar.md K-D2-05).
 *
 * Gönderimden HEMEN önce: genel anahtar (whatsapp.enabled), ayarlar, rıza ve engel (MessagingGate, TG-SEC-14),
 * başvurunun hâlâ onaylı olması, etkinlik (silinmemiş, iptal kuralı, Zoom bağlantısı) ve şablon. Ardından hız sınırı
 * (dakikada whatsapp.rate_per_minute; aşılırsa iş deneme sayılmadan kuyruğa geri bırakılır) ve "sahiplenme":
 * claimed_at atomik olarak yazılır, sonra Meta'ya istek gider.
 *
 * En çok bir kez: satır "Sırada" değilse iş hiçbir şey yapmaz (yinelenen iş); sahiplenilmiş ama sonuçlanmamış satır
 * (süreç istek sırasında çöktü) yeniden gönderilmez, "sonuç bilinmiyor" olarak İletilemedi'ye düşer.
 */
final readonly class DeliverySender
{
    public const string RATE_LIMIT_KEY = 'whatsapp-send:';

    public function __construct(
        private WhatsAppConfig $config,
        private WhatsAppClient $client,
        private MessagingGate $gate,
        private WebhookProcessor $webhooks,
    ) {}

    /**
     * @return int|null kuyruğa geri bırakma beklemesi (saniye); iş bittiyse null
     */
    public function send(int $deliveryId): ?int
    {
        $delivery = MessageDelivery::query()->with(['registration', 'event', 'template'])->find($deliveryId);

        if (! $delivery instanceof MessageDelivery || $delivery->status !== DeliveryStatus::Queued) {
            return null;
        }

        if (! $this->config->enabled()) {
            $this->markPending($delivery, 'Gönderim ayarlardan kapalıydı; açılınca "Gönderilmeyenlere Gönder" ile gönderilir.');

            return null;
        }

        if (! $this->config->isConfigured()) {
            $this->markFailed($delivery, new GraphError(GraphError::LOCAL, 'WhatsApp ayarları eksik', implode(', ', $this->config->missing())));

            return null;
        }

        $problem = $this->localProblem($delivery);

        if ($problem !== null) {
            $this->markFailed($delivery, new GraphError(GraphError::LOCAL, $problem));

            return null;
        }

        $registration = $delivery->registration;
        $template = $delivery->template;
        $phone = $registration->phone();

        if ($template === null || ! $phone instanceof PhoneNumber) {
            return null;
        }

        try {
            $filled = $template->message()->fill(TemplateValues::for($registration, $delivery->event));
        } catch (InvalidTemplate $exception) {
            $this->markFailed($delivery, new GraphError(GraphError::LOCAL, $exception->getMessage()));

            return null;
        }

        $limiterKey = self::RATE_LIMIT_KEY.$this->config->phoneNumberId();

        if (RateLimiter::tooManyAttempts($limiterKey, $this->config->ratePerMinute())) {
            return max(1, RateLimiter::availableIn($limiterKey));
        }

        RateLimiter::hit($limiterKey, 60);

        if (! $this->claim($delivery)) {
            $this->markFailed($delivery, GraphError::unknownOutcome('Önceki deneme yarıda kaldı.'));

            return null;
        }

        $result = $this->client->sendTemplate($phone->digits(), $filled, StatusUpdate::callbackDataFor($delivery->id));

        if ($result->isAccepted() && $result->wamid !== null) {
            $this->markSent($delivery, $result->wamid);

            return null;
        }

        $error = $result->error ?? GraphError::unknownOutcome('Bilinmeyen yanıt.');
        $delivery->refresh();
        $delay = $this->config->retryPolicy()->delayAfter($delivery->attempts, $error);

        if ($error->isConfigurationProblem()) {
            Log::warning('WhatsApp gönderimi ayar hatasıyla reddedildi.', ['delivery' => $delivery->id, 'code' => $error->code]);
        }

        if ($delay === null) {
            $this->markFailed($delivery, $error);

            return null;
        }

        $this->markRetrying($delivery, $error, $delay);

        return $delay;
    }

    /**
     * Kuyruk işi beklenmedik biçimde tükendi (ör. art arda istisna): satır hâlâ sonuçsuzsa İletilemedi.
     */
    public function markAbandoned(int $deliveryId): void
    {
        $delivery = MessageDelivery::query()->find($deliveryId);

        if ($delivery instanceof MessageDelivery && in_array($delivery->status, [DeliveryStatus::Queued, DeliveryStatus::Pending], true)) {
            $this->markFailed($delivery, GraphError::unknownOutcome('Gönderim işi tamamlanamadı.'));
        }
    }

    /**
     * Gönderimden hemen önceki yerel denetimler; sorun yoksa null.
     */
    private function localProblem(MessageDelivery $delivery): ?string
    {
        $registration = $delivery->registration;
        $event = $delivery->event;
        $template = $delivery->template;

        $block = $this->gate->reason($registration);

        if ($block instanceof MessagingBlock) {
            return $block->message();
        }

        if ($registration->status !== RegistrationStatus::Approved) {
            return 'Başvuru artık onaylı değil.';
        }

        if ($template === null || ! $template->is_active) {
            return 'Şablon kullanımdan kaldırıldı.';
        }

        if ($event->trashed()) {
            return 'Etkinlik silindi.';
        }

        if ($event->isCancelled() && ! $delivery->template_type->allowedForCancelledEvent()) {
            return 'Etkinlik iptal edildi.';
        }

        if ($delivery->template_type->requiresJoinDetails() && $event->zoomAccess() === null) {
            return 'Etkinlikte Zoom bağlantısı tanımlı değil.';
        }

        return null;
    }

    private function claim(MessageDelivery $delivery): bool
    {
        return MessageDelivery::query()
            ->whereKey($delivery->id)
            ->where('status', DeliveryStatus::Queued->value)
            ->whereNull('claimed_at')
            ->update([
                'claimed_at' => CarbonImmutable::now(),
                'attempts' => DB::raw('attempts + 1'),
                'next_attempt_at' => null,
                'updated_at' => CarbonImmutable::now(),
            ]) === 1;
    }

    private function markSent(MessageDelivery $delivery, string $wamid): void
    {
        DB::transaction(static function () use ($delivery, $wamid): void {
            $locked = MessageDelivery::query()->lockForUpdate()->find($delivery->id);

            if (! $locked instanceof MessageDelivery) {
                return;
            }

            // Webhook (biz_opaque_callback_data ile) yanıttan önce gelmiş olabilir: durum geri gitmez.
            $locked->status = $locked->status->afterWebhook(DeliveryStatus::Sent);
            $locked->wamid ??= $wamid;
            $locked->sent_at ??= CarbonImmutable::now();
            $locked->claimed_at = null;
            $locked->error_code = null;
            $locked->error_title = null;
            $locked->error_detail = null;
            $locked->save();
        });

        $this->webhooks->reconcile($wamid);
    }

    private function markRetrying(MessageDelivery $delivery, GraphError $error, int $delay): void
    {
        MessageDelivery::query()->whereKey($delivery->id)->update([
            'claimed_at' => null,
            'next_attempt_at' => CarbonImmutable::now()->addSeconds($delay),
            'error_code' => $error->code > 0 ? $error->code : null,
            'error_title' => mb_substr('Yeniden denenecek: '.$error->reason(), 0, 191),
            'error_detail' => $error->maskedDetail(),
            'updated_at' => CarbonImmutable::now(),
        ]);
    }

    private function markPending(MessageDelivery $delivery, string $note): void
    {
        MessageDelivery::query()->whereKey($delivery->id)->where('status', DeliveryStatus::Queued->value)->update([
            'status' => DeliveryStatus::Pending->value,
            'queued_at' => null,
            'error_code' => null,
            'error_title' => mb_substr($note, 0, 191),
            'error_detail' => null,
            'updated_at' => CarbonImmutable::now(),
        ]);
    }

    private function markFailed(MessageDelivery $delivery, GraphError $error): void
    {
        MessageDelivery::query()->whereKey($delivery->id)->whereIn('status', [DeliveryStatus::Queued->value, DeliveryStatus::Pending->value])->update([
            'status' => DeliveryStatus::Failed->value,
            'failed_at' => CarbonImmutable::now(),
            'claimed_at' => null,
            'next_attempt_at' => null,
            'error_code' => $error->code > 0 ? $error->code : null,
            'error_title' => mb_substr($error->code === GraphError::LOCAL && $error->title !== '' ? $error->title : $error->reason(), 0, 191),
            'error_detail' => $error->maskedDetail(),
            'updated_at' => CarbonImmutable::now(),
        ]);
    }
}
