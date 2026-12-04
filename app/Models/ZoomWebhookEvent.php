<?php

declare(strict_types=1);

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Zoom webhook idempotency kaydı (#67, Epic #41).
 *
 * Kişisel veri içermez (yalnızca olay anahtarı, olay türü, toplantı kimliği ve geçiş hakkı bağı).
 * 90 günden eski kayıtlar günlük cron göreviyle temizlenir.
 *
 * @property int $id
 * @property string $event_key
 * @property string $event_type
 * @property string|null $zoom_meeting_id
 * @property int|null $event_join_pass_id
 * @property CarbonImmutable|null $processed_at
 * @property CarbonImmutable $created_at
 * @property-read EventJoinPass|null $joinPass
 */
#[Fillable([
    'event_key',
    'event_type',
    'zoom_meeting_id',
    'event_join_pass_id',
    'processed_at',
    'created_at',
])]
class ZoomWebhookEvent extends Model
{
    public const null UPDATED_AT = null;

    public const int RETENTION_DAYS = 90;

    /**
     * @return BelongsTo<EventJoinPass, $this>
     */
    public function joinPass(): BelongsTo
    {
        return $this->belongsTo(EventJoinPass::class, 'event_join_pass_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'processed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
        ];
    }
}
