<?php

declare(strict_types=1);

namespace App\Domain\WhatsApp;

use Carbon\CarbonImmutable;

/**
 * WhatsApp Business hesabı webhook gövdesinin ayrıştırıcısı (object = "whatsapp_business_account").
 * Yalnızca mesaj durumları (statuses) okunur; gelen kullanıcı mesajları (messages) işlenmez ve saklanmaz.
 */
final class WebhookPayload
{
    public const string OBJECT = 'whatsapp_business_account';

    /** Bir istekte işlenecek en çok durum (aşırı büyük gövdeye karşı). */
    public const int MAX_STATUSES = 1000;

    /**
     * @param  array<mixed>  $payload
     * @return list<StatusUpdate>
     */
    public static function statuses(array $payload): array
    {
        if (($payload['object'] ?? null) !== self::OBJECT || ! is_array($payload['entry'] ?? null)) {
            return [];
        }

        $updates = [];

        foreach ($payload['entry'] as $entry) {
            foreach (is_array($entry) && is_array($entry['changes'] ?? null) ? $entry['changes'] : [] as $change) {
                $value = is_array($change) && is_array($change['value'] ?? null) ? $change['value'] : [];

                foreach (is_array($value['statuses'] ?? null) ? $value['statuses'] : [] as $status) {
                    $update = is_array($status) ? self::status($status) : null;

                    if ($update instanceof StatusUpdate) {
                        $updates[] = $update;
                    }

                    if (count($updates) >= self::MAX_STATUSES) {
                        return $updates;
                    }
                }
            }
        }

        return $updates;
    }

    /**
     * @param  array<mixed>  $status
     */
    private static function status(array $status): ?StatusUpdate
    {
        $wamid = $status['id'] ?? null;
        $raw = $status['status'] ?? null;

        if (! is_string($wamid) || $wamid === '' || strlen($wamid) > 191 || ! is_string($raw) || $raw === '') {
            return null;
        }

        $timestamp = $status['timestamp'] ?? null;
        $errors = is_array($status['errors'] ?? null) ? $status['errors'] : [];
        $firstError = is_array($errors[0] ?? null) ? $errors[0] : null;
        $callback = $status['biz_opaque_callback_data'] ?? null;

        return new StatusUpdate(
            wamid: $wamid,
            rawStatus: substr($raw, 0, 20),
            status: DeliveryStatus::fromWebhook($raw),
            occurredAt: is_numeric($timestamp) ? CarbonImmutable::createFromTimestampUTC((int) $timestamp) : null,
            error: $firstError === null ? null : GraphError::fromWebhook($firstError),
            callbackData: is_string($callback) ? substr($callback, 0, 512) : null,
        );
    }
}
