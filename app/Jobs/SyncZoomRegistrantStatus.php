<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Domain\Zoom\SdkSignatureGenerator;
use App\Exceptions\ZoomException;
use App\Models\Event;
use App\Models\EventJoinPass;
use App\Support\Zoom\ZoomClient;
use App\Support\Zoom\ZoomConfig;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\Attributes\Backoff;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Geçici ağ/API hatası sonrası Zoom registrant durum eşitleme kuyruk yedeği (#67, TG-ARC-02).
 *
 * `meeting.participant_joined` webhook'u normal akışta 2 sn zaman aşımıyla senkron `deny` çağırır;
 * yalnızca geçici ağ/5xx/429 hatasında bu kuyruk işi devreye girer. Moderatör bu arada geçiş hakkını
 * sıfırladıysa (joined_at ve revoked_at boşsa) bayat `deny` isteği atlanır.
 */
#[Backoff(30)]
#[Tries(3)]
final class SyncZoomRegistrantStatus implements ShouldQueue
{
    use Queueable;

    /**
     * @param  'approve'|'deny'  $action
     */
    public function __construct(
        public readonly int $joinPassId,
        public readonly string $action = 'deny',
    ) {}

    public function handle(ZoomClient $client, ZoomConfig $config): void
    {
        if (! $config->isEnabled() || ! $config->hasOAuthCredentials()) {
            return;
        }

        $pass = EventJoinPass::query()->with('event')->find($this->joinPassId);

        if (! $pass instanceof EventJoinPass) {
            return;
        }

        $event = $pass->event;

        if (! $event instanceof Event || ! is_string($event->zoom_external_id)) {
            return;
        }

        $meetingNumber = SdkSignatureGenerator::normalizeMeetingNumber($event->zoom_external_id);
        $registrantId = is_string($pass->zoom_registrant_id) ? trim($pass->zoom_registrant_id) : '';

        if ($meetingNumber === '' || $registrantId === '') {
            return;
        }

        // Moderatör kuyruk bekleme süresi içinde hakkı sıfırladıysa bayat deny çağrısını uygulama.
        if ($this->action === 'deny' && ! $pass->isLocked() && ! $pass->isRevoked()) {
            return;
        }

        $client->updateRegistrantStatus(
            meetingId: $meetingNumber,
            registrantId: $registrantId,
            syntheticEmail: $pass->synthetic_email,
            action: $this->action,
        );
    }

    public function failed(Throwable $exception): void
    {
        Log::warning('Zoom registrant durum eşitleme işi tüm denemelerde başarısız oldu.', [
            'event_join_pass_id' => $this->joinPassId,
            'action' => $this->action,
            'status' => $exception instanceof ZoomException ? $exception->status : null,
            'exception' => $exception::class,
        ]);
    }
}
