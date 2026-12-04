<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Domain\Zoom\SdkSignatureGenerator;
use App\Events\MemberAnonymized;
use App\Events\ParticipantAnonymized;
use App\Jobs\DeleteZoomRegistrant;
use App\Models\Event;
use App\Models\EventJoinPass;
use App\Support\Zoom\ZoomConfig;
use Illuminate\Database\Eloquent\Builder;

/**
 * KVKK anonimleştirme (TG-SEC-15, #67): üye veya katılımcı anonimleştirildiğinde
 * silinmemiş Zoom toplantıları için uzak registrant silme işini kuyruğa alır ve yerel
 * `event_join_passes` satırlarındaki hassas Zoom alanlarını (`zoom_join_url`, `zoom_registrant_id`) temizler.
 */
final readonly class ScrubEventJoinPasses
{
    public function __construct(
        private ZoomConfig $config,
    ) {}

    public function handle(MemberAnonymized|ParticipantAnonymized $event): void
    {
        if ($event instanceof MemberAnonymized) {
            $query = EventJoinPass::query()->where('member_id', $event->memberId);
            $this->dispatchRemoteDeletes($query);
            $query->update([
                'zoom_join_url' => null,
                'zoom_registrant_id' => null,
            ]);

            return;
        }

        if ($event->registrationIds === []) {
            return;
        }

        $query = EventJoinPass::query()->whereIn('event_registration_id', $event->registrationIds);
        $this->dispatchRemoteDeletes($query);
        $query->update([
            'zoom_join_url' => null,
            'zoom_registrant_id' => null,
        ]);
    }

    /**
     * @param  Builder<EventJoinPass>  $baseQuery
     */
    private function dispatchRemoteDeletes(Builder $baseQuery): void
    {
        if (! $this->config->isEnabled() || ! $this->config->hasOAuthCredentials()) {
            return;
        }

        $passes = (clone $baseQuery)
            ->whereNotNull('zoom_registrant_id')
            ->with('event')
            ->get(['id', 'event_id', 'zoom_registrant_id']);

        foreach ($passes as $pass) {
            $registrantId = is_string($pass->zoom_registrant_id) ? trim($pass->zoom_registrant_id) : '';
            $event = $pass->event;

            if ($registrantId === '' || ! $event instanceof Event || $event->trashed() || ! is_string($event->zoom_external_id)) {
                continue;
            }

            $meetingNumber = SdkSignatureGenerator::normalizeMeetingNumber($event->zoom_external_id);

            if ($meetingNumber === '') {
                continue;
            }

            DeleteZoomRegistrant::dispatch($meetingNumber, $registrantId);
        }
    }
}
