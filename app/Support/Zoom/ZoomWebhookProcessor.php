<?php

declare(strict_types=1);

namespace App\Support\Zoom;

use App\Domain\Zoom\SdkSignatureGenerator;
use App\Domain\Zoom\SyntheticEmail;
use App\Domain\Zoom\ZoomWebhookVerifier;
use App\Exceptions\ZoomException;
use App\Jobs\SyncZoomRegistrantStatus;
use App\Models\Event;
use App\Models\EventJoinPass;
use App\Models\ZoomWebhookEvent;
use Carbon\CarbonImmutable;
use DateTimeInterface;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Zoom Webhook olay işleyicisi (#67, Epic #41, TG-ARC-02, TG-SEC-13).
 *
 * - Her olayı `zoom_webhook_events.event_key` üzerinden idempotent kaydeder (kişisel veri saklamaz).
 * - `meeting.participant_joined`: geçiş hakkını `joined_at` + `is_in_meeting = true` olarak işaretler ve
 *   Hostinger cron kısıtı nedeniyle (TG-ARC-02) 2 sn zaman aşımıyla senkron `deny` çağırır; geçici ağ/API
 *   hatasında `SyncZoomRegistrantStatus` kuyruk yedeğini devreye alır.
 * - `meeting.participant_left` / `meeting.ended`: `left_at` ve `is_in_meeting = false` günceller.
 */
final readonly class ZoomWebhookProcessor
{
    public const int SYNC_DENY_TIMEOUT_SECONDS = 2;

    public const int SYNC_DENY_LOCK_WAIT_SECONDS = 1;

    public const string OUTCOME_PROCESSED = 'processed';

    public const string OUTCOME_DUPLICATE = 'duplicate';

    public const string OUTCOME_IGNORED = 'ignored';

    public function __construct(
        private ZoomConfig $config,
        private ZoomClient $client,
        private ZoomWebhookVerifier $verifier,
    ) {}

    /**
     * @param  array<string, mixed>  $payload
     */
    public function process(array $payload, string $rawBody, ?DateTimeInterface $now = null): string
    {
        $nowUtc = CarbonImmutable::instance($now ?? Carbon::now())->utc();
        $eventType = is_string($payload['event'] ?? null) ? trim($payload['event']) : '';

        if ($eventType === '') {
            return self::OUTCOME_IGNORED;
        }

        /** @var array<string, mixed> $bodyPayload */
        $bodyPayload = is_array($payload['payload'] ?? null) ? $payload['payload'] : [];
        /** @var array<string, mixed> $object */
        $object = is_array($bodyPayload['object'] ?? null) ? $bodyPayload['object'] : [];
        /** @var array<string, mixed> $participant */
        $participant = is_array($object['participant'] ?? null) ? $object['participant'] : [];

        $meetingId = $this->extractMeetingId($object);
        $registrantId = $this->stringField($participant, 'registrant_id');
        $participantEmail = $this->stringField($participant, 'email');
        $participantUserId = $this->scalarStringField($participant, 'user_id');
        $objectUuid = $this->stringField($object, 'uuid');
        $eventTimestamp = $this->extractEventTimestamp($payload, $object, $participant);

        $participantKey = match ($eventType) {
            ZoomWebhookVerifier::EVENT_PARTICIPANT_JOINED,
            ZoomWebhookVerifier::EVENT_PARTICIPANT_LEFT => $registrantId
                ?? ($participantEmail !== null && SyntheticEmail::isSynthetic($participantEmail) ? strtolower($participantEmail) : null)
                ?? $participantUserId,
            ZoomWebhookVerifier::EVENT_MEETING_ENDED => $objectUuid,
            default => null,
        };

        $eventKey = $this->verifier->eventKey(
            eventType: $eventType,
            meetingId: $meetingId,
            participantIdentifier: $participantKey,
            eventTimestamp: $eventTimestamp,
            rawBody: $rawBody,
        );

        /** @var array{outcome: string, pendingDeny: array{pass: EventJoinPass, meetingId: string, registrantId: string}|null} $result */
        $result = DB::transaction(function () use (
            $eventKey,
            $eventType,
            $meetingId,
            $registrantId,
            $participantEmail,
            $participant,
            $object,
            $nowUtc,
        ): array {
            $record = $this->claimWebhookEvent($eventKey, $eventType, $meetingId !== '' ? $meetingId : null, $nowUtc);

            if (! $record instanceof ZoomWebhookEvent) {
                return ['outcome' => self::OUTCOME_DUPLICATE, 'pendingDeny' => null];
            }

            $matchedPass = null;
            $pendingDeny = null;

            if ($eventType === ZoomWebhookVerifier::EVENT_PARTICIPANT_JOINED) {
                [$matchedPass, $pendingDeny] = $this->handleParticipantJoined($meetingId, $registrantId, $participantEmail, $participant, $nowUtc);
            } elseif ($eventType === ZoomWebhookVerifier::EVENT_PARTICIPANT_LEFT) {
                $matchedPass = $this->handleParticipantLeft($meetingId, $registrantId, $participantEmail, $participant, $nowUtc);
            } elseif ($eventType === ZoomWebhookVerifier::EVENT_MEETING_ENDED) {
                $this->handleMeetingEnded($meetingId, $object, $nowUtc);
            }

            $record->forceFill([
                'event_join_pass_id' => $matchedPass?->id,
                'processed_at' => $nowUtc,
            ])->save();

            $outcome = in_array($eventType, [
                ZoomWebhookVerifier::EVENT_PARTICIPANT_JOINED,
                ZoomWebhookVerifier::EVENT_PARTICIPANT_LEFT,
                ZoomWebhookVerifier::EVENT_MEETING_ENDED,
            ], true) ? self::OUTCOME_PROCESSED : self::OUTCOME_IGNORED;

            return ['outcome' => $outcome, 'pendingDeny' => $pendingDeny];
        });

        if ($result['pendingDeny'] !== null) {
            $this->denySynchronouslyWithFallback(
                $result['pendingDeny']['pass'],
                $result['pendingDeny']['meetingId'],
                $result['pendingDeny']['registrantId'],
            );
        }

        return $result['outcome'];
    }

    /**
     * 90 günden eski `zoom_webhook_events` satırlarını siler (routes/console.php günlük temizlik).
     */
    public function pruneExpired(?DateTimeInterface $now = null, int $retentionDays = ZoomWebhookEvent::RETENTION_DAYS): int
    {
        $cutoff = CarbonImmutable::instance($now ?? Carbon::now())->utc()->subDays(max(1, $retentionDays));

        return ZoomWebhookEvent::query()
            ->where('created_at', '<', $cutoff)
            ->delete();
    }

    /**
     * @param  array<string, mixed>  $participant
     * @return array{0: EventJoinPass|null, 1: array{pass: EventJoinPass, meetingId: string, registrantId: string}|null}
     */
    private function handleParticipantJoined(
        string $meetingId,
        ?string $registrantId,
        ?string $participantEmail,
        array $participant,
        CarbonImmutable $nowUtc,
    ): array {
        $pass = $this->matchPass($meetingId, $registrantId, $participantEmail);

        if (! $pass instanceof EventJoinPass) {
            return [null, null];
        }

        $joinedAt = $this->parseDateTime($this->stringField($participant, 'join_time')) ?? $nowUtc;
        $effectiveRegistrantId = $pass->zoom_registrant_id ?? $registrantId;

        if ($pass->left_at !== null && $joinedAt->lessThanOrEqualTo($pass->left_at)) {
            if ($pass->joined_at === null) {
                $pass->forceFill(['joined_at' => $joinedAt])->save();
            }
        } else {
            $pass->forceFill([
                'joined_at' => $joinedAt,
                'left_at' => null,
                'is_in_meeting' => true,
            ])->save();
        }

        $pendingDeny = ($effectiveRegistrantId !== null && $effectiveRegistrantId !== '' && $meetingId !== '' && $this->config->isEnabled() && $this->config->hasOAuthCredentials())
            ? ['pass' => $pass, 'meetingId' => $meetingId, 'registrantId' => $effectiveRegistrantId]
            : null;

        return [$pass, $pendingDeny];
    }

    /**
     * @param  array<string, mixed>  $participant
     */
    private function handleParticipantLeft(
        string $meetingId,
        ?string $registrantId,
        ?string $participantEmail,
        array $participant,
        CarbonImmutable $nowUtc,
    ): ?EventJoinPass {
        $pass = $this->matchPass($meetingId, $registrantId, $participantEmail);

        if (! $pass instanceof EventJoinPass) {
            return null;
        }

        $leftAt = $this->parseDateTime($this->stringField($participant, 'leave_time')) ?? $nowUtc;

        if ($pass->joined_at !== null && $leftAt->lessThan($pass->joined_at)) {
            return $pass;
        }

        if ($pass->left_at !== null && $leftAt->lessThan($pass->left_at)) {
            return $pass;
        }

        $pass->forceFill([
            'left_at' => $leftAt,
            'is_in_meeting' => false,
        ])->save();

        return $pass;
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function handleMeetingEnded(string $meetingId, array $object, CarbonImmutable $nowUtc): void
    {
        if ($meetingId === '') {
            return;
        }

        $event = Event::query()->withTrashed()->where('zoom_external_id', $meetingId)->first();

        if (! $event instanceof Event) {
            return;
        }

        $endedAt = $this->parseDateTime($this->stringField($object, 'end_time')) ?? $nowUtc;

        EventJoinPass::query()
            ->where('event_id', $event->id)
            ->where('is_in_meeting', true)
            ->where(static function ($query) use ($endedAt): void {
                $query->whereNull('joined_at')->orWhere('joined_at', '<=', $endedAt);
            })
            ->whereNull('left_at')
            ->update([
                'left_at' => $endedAt,
                'is_in_meeting' => false,
                'updated_at' => $nowUtc,
            ]);

        EventJoinPass::query()
            ->where('event_id', $event->id)
            ->where('is_in_meeting', true)
            ->where(static function ($query) use ($endedAt): void {
                $query->whereNull('joined_at')->orWhere('joined_at', '<=', $endedAt);
            })
            ->update([
                'is_in_meeting' => false,
                'updated_at' => $nowUtc,
            ]);
    }

    private function denySynchronouslyWithFallback(EventJoinPass $pass, string $meetingId, string $registrantId): void
    {
        try {
            $this->client->updateRegistrantStatus(
                meetingId: $meetingId,
                registrantId: $registrantId,
                syntheticEmail: $pass->synthetic_email,
                action: 'deny',
                timeout: self::SYNC_DENY_TIMEOUT_SECONDS,
                retryOnUnauthorized: false,
                lockWaitSeconds: self::SYNC_DENY_LOCK_WAIT_SECONDS,
                totalBudgetSeconds: (float) self::SYNC_DENY_TIMEOUT_SECONDS,
            );
        } catch (ZoomException $exception) {
            Log::warning('Zoom webhook senkron deny isteği başarısız oldu.', [
                'event_join_pass_id' => $pass->id,
                'zoom_meeting_id' => $meetingId,
                'status' => $exception->status,
                'transient' => $exception->isTransient(),
            ]);

            if ($exception->isTransient()) {
                SyncZoomRegistrantStatus::dispatch($pass->id, 'deny');
            }
        }
    }

    private function matchPass(string $meetingId, ?string $registrantId, ?string $participantEmail): ?EventJoinPass
    {
        if ($meetingId === '') {
            return null;
        }

        $event = Event::query()->withTrashed()->where('zoom_external_id', $meetingId)->first();

        if (! $event instanceof Event) {
            return null;
        }

        if ($registrantId !== null) {
            $byRegistrant = EventJoinPass::query()
                ->where('event_id', $event->id)
                ->where('zoom_registrant_id', $registrantId)
                ->first();

            if ($byRegistrant instanceof EventJoinPass) {
                return $byRegistrant;
            }
        }

        if ($participantEmail !== null && SyntheticEmail::isSynthetic($participantEmail)) {
            return EventJoinPass::query()
                ->where('event_id', $event->id)
                ->where('synthetic_email', strtolower($participantEmail))
                ->first();
        }

        return null;
    }

    private function claimWebhookEvent(
        string $eventKey,
        string $eventType,
        ?string $meetingId,
        CarbonImmutable $nowUtc,
    ): ?ZoomWebhookEvent {
        try {
            return ZoomWebhookEvent::query()->create([
                'event_key' => $eventKey,
                'event_type' => mb_substr($eventType, 0, 80),
                'zoom_meeting_id' => $meetingId !== null ? mb_substr($meetingId, 0, 64) : null,
                'created_at' => $nowUtc,
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $object
     */
    private function extractMeetingId(array $object): string
    {
        $raw = $this->scalarStringField($object, 'id');

        return $raw !== null ? SdkSignatureGenerator::normalizeMeetingNumber($raw) : '';
    }

    /**
     * @param  array<string, mixed>  $payload
     * @param  array<string, mixed>  $object
     * @param  array<string, mixed>  $participant
     */
    private function extractEventTimestamp(array $payload, array $object, array $participant): ?string
    {
        return $this->scalarStringField($payload, 'event_ts')
            ?? $this->stringField($participant, 'join_time')
            ?? $this->stringField($participant, 'leave_time')
            ?? $this->stringField($object, 'end_time');
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function stringField(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed !== '' ? $trimmed : null;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function scalarStringField(array $data, string $key): ?string
    {
        $value = $data[$key] ?? null;

        if (! is_string($value) && ! is_int($value)) {
            return null;
        }

        $trimmed = trim((string) $value);

        return $trimmed !== '' ? $trimmed : null;
    }

    private function parseDateTime(?string $raw): ?CarbonImmutable
    {
        if ($raw === null) {
            return null;
        }

        try {
            return CarbonImmutable::parse($raw)->utc();
        } catch (Throwable) {
            return null;
        }
    }
}
