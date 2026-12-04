<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\MemberAnonymized;
use App\Events\ParticipantAnonymized;
use App\Models\EventJoinPass;

/**
 * KVKK anonimleştirme (TG-SEC-15, #67): üye veya katılımcı anonimleştirildiğinde
 * `event_join_passes` satırlarındaki hassas Zoom alanlarını (`zoom_join_url`, `zoom_registrant_id`) temizler.
 */
final readonly class ScrubEventJoinPasses
{
    public function handle(MemberAnonymized|ParticipantAnonymized $event): void
    {
        if ($event instanceof MemberAnonymized) {
            EventJoinPass::query()
                ->where('member_id', $event->memberId)
                ->update([
                    'zoom_join_url' => null,
                    'zoom_registrant_id' => null,
                ]);

            return;
        }

        if ($event->registrationIds === []) {
            return;
        }

        EventJoinPass::query()
            ->whereIn('event_registration_id', $event->registrationIds)
            ->update([
                'zoom_join_url' => null,
                'zoom_registrant_id' => null,
            ]);
    }
}
