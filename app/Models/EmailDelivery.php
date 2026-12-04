<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Events\EmailDeliveryStatus;
use App\Domain\Events\EmailDeliveryType;
use Carbon\CarbonImmutable;
use Database\Factories\EmailDeliveryFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Etkinlik e-posta gönderim kaydı (#65, Epic #41).
 *
 * @property int $id
 * @property int $event_id
 * @property int|null $event_registration_id
 * @property int|null $member_id
 * @property EmailDeliveryType $type
 * @property EmailDeliveryStatus $status
 * @property string|null $subject
 * @property string|null $body
 * @property string|null $error_summary
 * @property CarbonImmutable|null $sent_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Event $event
 * @property-read EventRegistration|null $registration
 * @property-read Member|null $member
 */
#[Fillable([
    'event_id',
    'event_registration_id',
    'member_id',
    'type',
    'status',
    'subject',
    'body',
    'error_summary',
    'sent_at',
])]
class EmailDelivery extends Model
{
    /** @use HasFactory<EmailDeliveryFactory> */
    use HasFactory;

    #[\Override]
    protected $attributes = [
        'status' => 'queued',
    ];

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
     * Alıcı e-posta adresi (anonimleştirilmiş, pasif veya engelli alıcıda null).
     */
    public function recipientEmail(): ?string
    {
        $member = $this->member;

        if ($member instanceof Member) {
            if (! $member->canSignIn() || BlockedEmail::isBlocked($member->email)) {
                return null;
            }

            return $member->email;
        }

        $registration = $this->registration;

        if (! $registration instanceof EventRegistration || $registration->isAnonymized()) {
            return null;
        }

        $email = $registration->email;

        if (! is_string($email) || $email === '' || BlockedEmail::isBlocked($email)) {
            return null;
        }

        return $email;
    }

    public function recipientName(): string
    {
        if ($this->member instanceof Member && is_string($this->member->full_name) && $this->member->full_name !== '') {
            return $this->member->full_name;
        }

        if ($this->registration instanceof EventRegistration && is_string($this->registration->full_name) && $this->registration->full_name !== '') {
            return $this->registration->full_name;
        }

        return 'Anonimleştirildi';
    }

    public function canResend(): bool
    {
        return $this->recipientEmail() !== null;
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ofType(Builder $query, EmailDeliveryType $type): void
    {
        $query->where($this->qualifyColumn('type'), $type->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function withStatus(Builder $query, EmailDeliveryStatus ...$statuses): void
    {
        $query->whereIn(
            $this->qualifyColumn('status'),
            array_map(static fn (EmailDeliveryStatus $status): string => $status->value, $statuses),
        );
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => EmailDeliveryType::class,
            'status' => EmailDeliveryStatus::class,
            'sent_at' => 'immutable_datetime',
        ];
    }
}
