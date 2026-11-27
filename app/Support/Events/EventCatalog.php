<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Models\Event;
use DateTimeInterface;
use Illuminate\Support\Carbon;

/**
 * Ziyaretçi tarafının etkinlik sorguları (denetleyiciler sorgu yazmaz, TG-TST-08; docs/kararlar.md K-D1-01).
 * Görünürlük her zaman modelin visible() kapsamıyladır (taslak, vakti gelmemiş zamanlanmış, arşiv, çöp kutusu yok).
 * Ziyaretçiye giden biçim YALNIZCA EventPublicView'dır (TG-APP-14): bu sınıf model döndürse de görünümler ve
 * site haritası onu EventPublicView'a çevirerek kullanır.
 *
 *   $catalog->upcoming()            // /etkinlikler: bitmemişler, başlangıç sırasıyla (iptaller rozetiyle listede kalır)
 *   $catalog->findVisible($slug)    // /etkinlik/{slug} ve katılım formu
 *   $catalog->forPreview($id)       // /onizleme/etkinlik/{id}: durumundan bağımsız
 */
final readonly class EventCatalog
{
    /** Liste ve ayrıntı sayfasında yüklenen ilişkiler (kart başına sorgu yok). */
    private const array WITH = ['talkSeries', 'media.variants'];

    /**
     * @return list<EventPublicView>
     */
    public function upcoming(?DateTimeInterface $now = null, ?int $limit = null): array
    {
        $now ??= Carbon::now();
        $query = Event::query()->visible()->upcoming($now)->ordered()->withApprovedCount()->with(self::WITH);

        if ($limit !== null) {
            $query->limit($limit);
        }

        return array_values($query->get()
            ->map(static fn (Event $event): EventPublicView => EventPublicView::fromModel($event, $now))
            ->all());
    }

    public function findVisible(string $slug): ?Event
    {
        return Event::query()->visible()->withSlug($slug)->withApprovedCount()->with(self::WITH)->first();
    }

    public function forPreview(int $id): ?Event
    {
        return Event::query()->withTrashed()->forPreview($id)->withApprovedCount()->with(self::WITH)->first();
    }

    /**
     * Site haritası: yaklaşan, görünür etkinliklerin adresi ve son güncellemesi (yalnızca gereken kolonlar).
     *
     * @return list<array{path: string, updated_at: DateTimeInterface|null}>
     */
    public function sitemapEntries(?DateTimeInterface $now = null): array
    {
        $entries = [];

        foreach (Event::query()->visible()->upcoming($now)->ordered()->get(['id', 'slug', 'updated_at']) as $event) {
            $entries[] = ['path' => $event->path(), 'updated_at' => $event->updated_at];
        }

        return $entries;
    }
}
