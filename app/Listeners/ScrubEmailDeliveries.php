<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\MemberAnonymized;
use App\Events\ParticipantAnonymized;
use App\Models\EmailDelivery;

/**
 * KVKK anonimleştirme (TG-SEC-15, #65): üye veya katılımcı anonimleştirildiğinde email_deliveries
 * satırlarındaki hassas bağları (member_id, event_registration_id) ve hata özetini temizler;
 * etkinlik bazlı sayısal istatistikler (event_id, type, status, sent_at) korunur.
 */
final readonly class ScrubEmailDeliveries
{
    public function handle(MemberAnonymized|ParticipantAnonymized $event): void
    {
        if ($event instanceof MemberAnonymized) {
            EmailDelivery::query()
                ->where('member_id', $event->memberId)
                ->update([
                    'member_id' => null,
                    'event_registration_id' => null,
                    'error_summary' => null,
                ]);

            return;
        }

        if ($event->registrationIds === []) {
            return;
        }

        EmailDelivery::query()
            ->whereIn('event_registration_id', $event->registrationIds)
            ->update([
                'event_registration_id' => null,
                'member_id' => null,
                'error_summary' => null,
            ]);
    }
}
