<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Carbon\CarbonImmutable;

/**
 * Webhook'taki tek bir mesaj durum bildirimi (entry[].changes[].value.statuses[]). Alıcı numarası (recipient_id)
 * bilinçli olarak taşınmaz: eşleştirme wamid ve biz_opaque_callback_data ile yapılır, kişisel veri saklanmaz.
 */
final readonly class StatusUpdate
{
    public function __construct(
        public string $wamid,
        public string $rawStatus,
        public ?DeliveryStatus $status,
        public ?CarbonImmutable $occurredAt,
        public ?GraphError $error = null,
        public ?string $callbackData = null,
    ) {}

    /**
     * İdempotentlik anahtarı: aynı mesajın aynı durumu (ve hatası) bir kez işlenir. Meta aynı bildirimi yeniden
     * gönderebilir (yanıt gecikirse); tekrar geldiğinde hiçbir şey değişmez.
     */
    public function eventKey(): string
    {
        return hash('sha256', implode('|', [$this->wamid, strtolower($this->rawStatus), (string) $this->error?->code]));
    }

    /**
     * biz_opaque_callback_data "delivery:42" ise 42.
     */
    public function deliveryId(): ?int
    {
        if ($this->callbackData === null || preg_match('/^delivery:(\d{1,19})$/', $this->callbackData, $match) !== 1) {
            return null;
        }

        return (int) $match[1];
    }

    public static function callbackDataFor(int $deliveryId): string
    {
        return 'delivery:'.$deliveryId;
    }
}
