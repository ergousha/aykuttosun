<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Zoom\JoinPassStatus;
use Carbon\CarbonImmutable;
use Database\Factories\EventJoinPassFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Tek kullanımlık site içi Zoom katılım geçiş hakkı (#66, Epic #41).
 *
 * @property int $id
 * @property int $event_id
 * @property int $event_registration_id
 * @property int $member_id
 * @property string $synthetic_email
 * @property string|null $zoom_registrant_id
 * @property string|null $zoom_join_url
 * @property CarbonImmutable|null $claimed_at
 * @property CarbonImmutable|null $joined_at
 * @property CarbonImmutable|null $left_at
 * @property bool $is_in_meeting
 * @property int $reset_count
 * @property CarbonImmutable|null $revoked_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Event $event
 * @property-read EventRegistration $registration
 * @property-read Member $member
 */
#[Fillable([
    'event_id',
    'event_registration_id',
    'member_id',
    'synthetic_email',
    'zoom_registrant_id',
    'zoom_join_url',
    'claimed_at',
    'joined_at',
    'left_at',
    'is_in_meeting',
    'reset_count',
    'revoked_at',
])]
#[Hidden(['zoom_join_url', 'zoom_registrant_id'])]
class EventJoinPass extends Model
{
    /** @use HasFactory<EventJoinPassFactory> */
    use HasFactory;

    #[\Override]
    protected $attributes = [
        'is_in_meeting' => false,
        'reset_count' => 0,
    ];

    public function status(): JoinPassStatus
    {
        return JoinPassStatus::fromState(
            revoked: $this->revoked_at !== null,
            isInMeeting: $this->is_in_meeting,
            hasLeft: $this->left_at !== null,
            hasJoined: $this->joined_at !== null,
            hasClaimed: $this->claimed_at !== null,
        );
    }

    public function isClaimed(): bool
    {
        return $this->claimed_at !== null;
    }

    /**
     * Üye gerçekten Zoom odasına katıldıysa (webhook `joined_at` yazdıysa) hak kilitlidir.
     */
    public function isLocked(): bool
    {
        return $this->joined_at !== null;
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withTrashed();
    }

    /**
     * @return BelongsTo<EventRegistration, $this>
     */
    public function registration(): BelongsTo
    {
        return $this->belongsTo(EventRegistration::class, 'event_registration_id');
    }

    /**
     * @return BelongsTo<Member, $this>
     */
    public function member(): BelongsTo
    {
        return $this->belongsTo(Member::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'zoom_join_url' => 'encrypted',
            'claimed_at' => 'immutable_datetime',
            'joined_at' => 'immutable_datetime',
            'left_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'is_in_meeting' => 'boolean',
            'reset_count' => 'integer',
        ];
    }
}
