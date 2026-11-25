<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * İşlenen WhatsApp durum bildirimi (TG-APP-18 idempotentlik; docs/kararlar.md K-D2-06). Ham gövde ve alıcı numarası
 * saklanmaz.
 *
 * @property int $id
 * @property string $event_key
 * @property string $wamid
 * @property string $status
 * @property int|null $error_code
 * @property CarbonImmutable|null $occurred_at
 * @property int|null $message_delivery_id
 * @property string $outcome applied | stale | unmatched | ignored
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
class WebhookEvent extends Model
{
    public const string APPLIED = 'applied';

    public const string STALE = 'stale';

    public const string UNMATCHED = 'unmatched';

    public const string IGNORED = 'ignored';

    /** Saklama süresi (gün). */
    public const int RETENTION_DAYS = 90;

    /**
     * @return BelongsTo<MessageDelivery, $this>
     */
    public function delivery(): BelongsTo
    {
        return $this->belongsTo(MessageDelivery::class, 'message_delivery_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'occurred_at' => 'immutable_datetime',
        ];
    }
}
