<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\WhatsApp\DeliveryKey;
use App\Domain\WhatsApp\DeliveryStatus;
use App\Domain\WhatsApp\TemplateType;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Kişi başına bir mesaj denemesi ve iletim durumu (TG-APP-17/18, TG-DB-08; docs/kararlar.md K-D2-04..06).
 * Satırları App\Support\WhatsApp\MessageDispatcher açar, App\Jobs\SendWhatsAppMessage gönderir,
 * App\Support\WhatsApp\WebhookProcessor günceller. Toplu atama kapalıdır (fillable yok): durum yalnızca bu sınıflarca
 * yazılır.
 *
 * @property int $id
 * @property int $event_id
 * @property int $event_registration_id
 * @property int|null $message_send_id
 * @property int|null $message_template_id
 * @property TemplateType $template_type
 * @property int $attempt_group
 * @property DeliveryStatus $status
 * @property string|null $wamid
 * @property string|null $recipient_masked
 * @property int $attempts
 * @property CarbonImmutable|null $claimed_at
 * @property CarbonImmutable|null $next_attempt_at
 * @property CarbonImmutable|null $queued_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $delivered_at
 * @property CarbonImmutable|null $read_at
 * @property CarbonImmutable|null $failed_at
 * @property int|null $error_code
 * @property string|null $error_title
 * @property string|null $error_detail
 * @property int|null $requested_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Event $event
 * @property-read EventRegistration $registration
 * @property-read MessageTemplate|null $template
 * @property-read MessageSend|null $send
 */
class MessageDelivery extends Model
{
    #[\Override]
    protected $attributes = [
        'status' => 'pending',
        'attempt_group' => 1,
        'attempts' => 0,
    ];

    public function key(): DeliveryKey
    {
        return new DeliveryKey($this->event_registration_id, $this->template_type, $this->attempt_group);
    }

    /**
     * Paneldeki neden: "İletilemedi" ise hata açıklaması (kodla), bekliyorsa not.
     */
    public function reasonText(): ?string
    {
        if ($this->error_title === null && $this->error_detail === null) {
            return null;
        }

        $parts = array_filter([$this->error_title, $this->error_detail], static fn (?string $part): bool => $part !== null && $part !== '');
        $text = implode(' — ', array_unique($parts));

        return $this->error_code !== null && $this->error_code > 0 ? $text.' (kod '.$this->error_code.')' : $text;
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
     * @return BelongsTo<MessageTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    /**
     * @return BelongsTo<MessageSend, $this>
     */
    public function send(): BelongsTo
    {
        return $this->belongsTo(MessageSend::class, 'message_send_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /**
     * Her başvurunun bu türdeki SON denemesi (en büyük deneme grubu).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function latestPerRegistration(Builder $query, TemplateType $type): void
    {
        $table = $this->getTable();

        $query->where($this->qualifyColumn('template_type'), $type->value)
            ->whereNotExists(static function (\Illuminate\Database\Query\Builder $newer) use ($table, $type): void {
                $newer->selectRaw('1')
                    ->from($table.' as newer')
                    ->whereColumn('newer.event_registration_id', $table.'.event_registration_id')
                    ->where('newer.template_type', $type->value)
                    ->whereColumn('newer.attempt_group', '>', $table.'.attempt_group');
            });
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template_type' => TemplateType::class,
            'status' => DeliveryStatus::class,
            'claimed_at' => 'immutable_datetime',
            'next_attempt_at' => 'immutable_datetime',
            'queued_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'delivered_at' => 'immutable_datetime',
            'read_at' => 'immutable_datetime',
            'failed_at' => 'immutable_datetime',
        ];
    }
}
