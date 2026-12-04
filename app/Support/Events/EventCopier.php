<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Domain\Media\MediaRole;
use App\Domain\Publishing\ContentStatus;
use App\Models\Event;
use Carbon\CarbonImmutable;
use DateTimeInterface;

/**
 * Haftalık tekrar (İG §4.7.1 "mevcut etkinlik kopyalanarak yeni haftalar hızla oluşturulabilmelidir";
 * docs/kararlar.md K-D1-05). Kopya her zaman TASLAK açılır; başlangıç verilen andadır ve bitiş, başvuru açılış ve son
 * başvuru anları aynı farkla kayar. Mecra, yer, kontenjan, onay biçimi, Zoom bilgileri ve katılım notu kopyalanır;
 * iptal bilgisi, başvurular ve kısa adres kopyalanmaz (kısa ad yeni tarihten üretilir). copied_from_id kaynağı
 * gösterir: "Önceki haftadan aktar" onu önerir.
 */
final readonly class EventCopier
{
    /** Kopyalanmayan öznitelikler. */
    private const array EXCEPT = [
        'id', 'slug', 'status', 'published_at', 'cancelled_at', 'cancellation_note', 'search_text', 'sort_order',
        'created_by', 'updated_by', 'created_at', 'updated_at', 'deleted_at', 'copied_from_id',
        'zoom_external_id', 'zoom_settings_synced_at',
    ];

    public function copy(Event $event, DateTimeInterface $startsAt): Event
    {
        $start = CarbonImmutable::instance($startsAt)->utc();
        $shift = static fn (?CarbonImmutable $moment): ?CarbonImmutable => $moment?->addSeconds((int) $event->starts_at->diffInSeconds($start, false));

        $copy = $event->replicate(self::EXCEPT);
        $extra = $event->isApiEmbeddedZoom()
            ? ['zoom_url' => null, 'zoom_meeting_id' => null, 'zoom_passcode' => null]
            : [];
        $copy->forceFill([
            ...$extra,
            'starts_at' => $start,
            'ends_at' => $shift($event->ends_at),
            'registration_opens_at' => $shift($event->registration_opens_at),
            'registration_closes_at' => $shift($event->registration_closes_at),
            'status' => ContentStatus::Draft,
            'published_at' => null,
            'copied_from_id' => $event->id,
        ]);
        $copy->save();

        $cover = $event->getMedia(MediaRole::Cover, readyOnly: false)->first();

        if ($cover !== null) {
            $copy->syncMedia(MediaRole::Cover, $cover);
        }

        return $copy;
    }
}
