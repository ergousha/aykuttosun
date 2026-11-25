<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\WhatsApp\SendAudience;
use App\Domain\WhatsApp\SendStatus;
use App\Domain\WhatsApp\SendTiming;
use App\Domain\WhatsApp\TemplateType;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Carbon;

/**
 * Gönderim emri: hemen veya zamanlanmış (İG §4.7.4; docs/kararlar.md K-D2-04). Kuyruğa verilmesi
 * App\Support\WhatsApp\MessageDispatcher'ındır; zamanlanmış emirleri zamanlayıcı dakikada bir işler.
 *
 * @property int $id
 * @property int $event_id
 * @property int|null $message_template_id
 * @property TemplateType $template_type
 * @property SendAudience $audience
 * @property list<int>|null $registration_ids
 * @property bool $resend
 * @property int|null $offset_minutes
 * @property CarbonImmutable|null $scheduled_for
 * @property SendStatus $status
 * @property CarbonImmutable|null $dispatched_at
 * @property CarbonImmutable|null $cancelled_at
 * @property string|null $cancel_reason
 * @property int $queued_count
 * @property int $skipped_count
 * @property array<string, int>|null $skipped_reasons
 * @property int|null $created_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Event $event
 * @property-read MessageTemplate|null $template
 */
#[Fillable([
    'event_id', 'message_template_id', 'template_type', 'audience', 'registration_ids', 'resend', 'offset_minutes',
    'scheduled_for', 'status', 'created_by',
])]
class MessageSend extends Model
{
    #[\Override]
    protected $attributes = [
        'status' => 'scheduled',
        'resend' => false,
        'queued_count' => 0,
        'skipped_count' => 0,
    ];

    /**
     * @return BelongsTo<Event, $this>
     */
    public function event(): BelongsTo
    {
        return $this->belongsTo(Event::class)->withTrashed();
    }

    /**
     * @return BelongsTo<MessageTemplate, $this>
     */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'message_template_id');
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * @return HasMany<MessageDelivery, $this>
     */
    public function deliveries(): HasMany
    {
        return $this->hasMany(MessageDelivery::class);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function scheduled(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), SendStatus::Scheduled->value);
    }

    /**
     * Anı gelmiş zamanlanmış emirler. Etkinliğe bağlı emirde an, etkinliğin GÜNCEL başlangıcından offset_minutes önce
     * hesaplanır (başlangıç değişince gönderim kayar); diğerlerinde scheduled_for.
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function due(Builder $query, DateTimeInterface $now): void
    {
        $at = CarbonImmutable::instance($now)->utc()->format('Y-m-d H:i:s');
        $table = $this->getTable();

        $query->where($this->qualifyColumn('status'), SendStatus::Scheduled->value)
            ->where(static function (Builder $due) use ($at, $table): void {
                $due->where(static function (Builder $fixed) use ($at, $table): void {
                    $fixed->whereNull($table.'.offset_minutes')->where($table.'.scheduled_for', '<=', $at);
                })->orWhereExists(static function (QueryBuilder $relative) use ($at, $table): void {
                    $relative->selectRaw('1')
                        ->from('events')
                        ->whereColumn('events.id', $table.'.event_id')
                        ->whereNotNull($table.'.offset_minutes')
                        ->whereRaw('DATE_SUB(events.starts_at, INTERVAL message_sends.offset_minutes MINUTE) <= ?', [$at]);
                });
            })
            ->orderBy($this->qualifyColumn('id'));
    }

    /**
     * Gönderimin anı: etkinliğe bağlıysa güncel başlangıçtan hesaplanır.
     */
    public function effectiveScheduledFor(): ?CarbonImmutable
    {
        if ($this->offset_minutes !== null) {
            return SendTiming::beforeStart($this->event->starts_at, $this->offset_minutes);
        }

        return $this->scheduled_for;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'template_type' => TemplateType::class,
            'audience' => SendAudience::class,
            'status' => SendStatus::class,
            'registration_ids' => 'array',
            'skipped_reasons' => 'array',
            'resend' => 'boolean',
            'scheduled_for' => 'immutable_datetime',
            'dispatched_at' => 'immutable_datetime',
            'cancelled_at' => 'immutable_datetime',
        ];
    }
}
