<?php

declare(strict_types=1);

namespace App\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Bir katılımcının kişisel verisi silindi (TG-SEC-15): süre dolunca anonimleştirme (D3) veya Admin'in "verisini sil"
 * işlemi (D1/D3) participants ve event_registrations satırlarını temizledikten SONRA yayınlar. Kişisel veri tutan
 * diğer tablolar (ör. WhatsApp gönderim kayıtlarındaki alıcı numarası ve mesaj metni, D2) bu olayı dinleyip kendi
 * satırlarını temizler. Olay kişisel veri taşımaz; yalnızca kimlikler.
 */
final readonly class ParticipantAnonymized
{
    use Dispatchable;

    /**
     * @param  list<int>  $registrationIds  temizlenen başvurular
     */
    public function __construct(
        public int $participantId,
        public array $registrationIds,
    ) {}
}
