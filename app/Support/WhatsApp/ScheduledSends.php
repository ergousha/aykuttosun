<?php

declare(strict_types=1);

namespace App\Support\WhatsApp;

use App\Models\MessageSend;
use App\Models\WebhookEvent;
use Carbon\CarbonImmutable;

/**
 * Zamanlanmış gönderimler (İG §4.7.4 "İleri Saatli Otomatik Gönderim"): zamanlayıcı her dakika dispatchDue()'yu
 * çağırır (routes/console.php, Schedule::call; K-AD-01). Anı gelen emirler kuyruğa verilir; iş kuyruğu aynı
 * zamanlayıcı çalışmasında boşaltılır. Gönderim kapalıyken veya ayarlar eksikken emirler bekler (kaybolmaz).
 *
 * Etkinliğe bağlı emirlerin anı (başlangıçtan N dakika önce) her seferinde etkinliğin GÜNCEL başlangıcından
 * hesaplanır: editör saati değiştirirse gönderim de kayar (MessageSend::effectiveScheduledFor).
 */
final readonly class ScheduledSends
{
    /** Bir zamanlayıcı çalışmasında kuyruğa verilecek en çok emir (kalan bir sonraki dakikaya). */
    public const int BATCH = 20;

    public function __construct(
        private MessageDispatcher $dispatcher,
        private WhatsAppConfig $config,
    ) {}

    /**
     * @return int kuyruğa verilen (veya iptal edilen) emir sayısı
     */
    public function dispatchDue(?CarbonImmutable $now = null): int
    {
        if ($this->config->sendingBlockedReason() !== null) {
            return 0;
        }

        $now ??= CarbonImmutable::now();
        $sends = MessageSend::query()->due($now)->limit(self::BATCH)->get();

        foreach ($sends as $send) {
            $this->dispatcher->dispatch($send);
        }

        return $sends->count();
    }

    /**
     * Saklama süresi geçmiş webhook kayıtlarını siler (günde bir).
     */
    public function pruneWebhookEvents(?CarbonImmutable $now = null): int
    {
        $cutoff = ($now ?? CarbonImmutable::now())->subDays(WebhookEvent::RETENTION_DAYS);

        return WebhookEvent::query()->where('created_at', '<', $cutoff)->delete();
    }
}
