<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Support\WhatsApp\DeliverySender;
use DateTimeInterface;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\MaxExceptions;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Tek alıcıya tek WhatsApp mesajı (TG-APP-17 "her alıcı için ayrı kuyruk işi"). database kuyruğu zamanlayıcıyla her
 * dakika en çok 50 saniye boşaltılır (K-AD-01). Gövde App\Support\WhatsApp\DeliverySender'dadır.
 *
 * Yeniden deneme kuyruğun deneme sayısıyla değil, satırdaki gönderim denemesi (attempts) ve ayardaki geri çekilme
 * dizisiyle yönetilir; hız sınırı beklemesi deneme sayılmaz. Bu yüzden iş deneme sınırsızdır ($tries = 0) ama
 * retryUntil() ile en çok bir gün yaşar; beklenmedik istisna en çok 3 kez tekrarlanır. İş hiçbir zaman uyumaz:
 * bekleme release($saniye) ile yapılır, zamanlayıcının 50 saniyesi tükenmez.
 */
#[Timeout(40)]
#[Backoff([60, 300, 900])]
#[MaxExceptions(3)]
#[Tries(0)]
final class SendWhatsAppMessage implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly int $deliveryId) {}

    public function retryUntil(): DateTimeInterface
    {
        return Carbon::now()->addDay();
    }

    public function handle(DeliverySender $sender): void
    {
        $delay = $sender->send($this->deliveryId);

        if ($delay !== null) {
            $this->release($delay);
        }
    }

    public function failed(?Throwable $exception): void
    {
        app(DeliverySender::class)->markAbandoned($this->deliveryId);
    }
}
