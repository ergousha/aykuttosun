<?php

declare(strict_types=1);

namespace App\Listeners;

use App\Events\ParticipantAnonymized;
use App\Models\MessageDelivery;

/**
 * Katılımcı anonimleştirilince (TG-SEC-15) WhatsApp gönderim kayıtlarındaki kişisel izleri siler: maskeli numara ve
 * Meta'nın hata ayrıntısı (numara geçebilir). Durumlar, zamanlar ve sayılar (etkinlik özeti) kalır. Mesaj metni ve
 * şablon değerleri zaten saklanmaz (docs/kararlar.md K-D2-08). Olay keşifle bağlanır (app/Listeners).
 */
final class ScrubMessageDeliveries
{
    public function handle(ParticipantAnonymized $event): void
    {
        if ($event->registrationIds === []) {
            return;
        }

        foreach (array_chunk($event->registrationIds, 500) as $ids) {
            MessageDelivery::query()
                ->whereIn('event_registration_id', $ids)
                ->update(['recipient_masked' => null, 'error_detail' => null]);
        }
    }
}
