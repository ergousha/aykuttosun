<?php

declare(strict_types=1);

namespace App\Support\Events;

use App\Models\Event;
use App\Models\EventRegistration;
use App\Models\Member;
use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Ziyaretçi ve üye tarafının etkinlik sorguları (denetleyiciler sorgu yazmaz, TG-TST-08; #65).
 * Görünürlük her zaman modelin visible() kapsamıyladır (taslak, vakti gelmemiş zamanlanmış, arşiv, çöp kutusu yok).
 * Ziyaretçiye ve üyeye giden etkinlik biçimi YALNIZCA EventPublicView'dır (TG-APP-14).
 *
 *   $catalog->upcoming()                       // /etkinlikler ve ana sayfa: yalnızca Açık Etkinlikler (registration_required = false)
 *   $catalog->upcomingTevhidhane()             // /etkinlikler/tevhidhane: yalnızca Tevhidhâne (registration_required = true)
 *   $catalog->findVisibleOpen($slug)           // /etkinlik/{slug}: yalnızca Açık Etkinlik
 *   $catalog->findVisibleTevhidhane($slug)     // /etkinlikler/tevhidhane/{slug}: yalnızca Tevhidhâne
 *   $catalog->forPreview($id)                  // /onizleme/etkinlik/{id}: durumundan bağımsız
 */
final readonly class EventCatalog
{
    /** Liste ve ayrıntı sayfasında yüklenen ilişkiler (kart başına sorgu yok). */
    private const array WITH = ['talkSeries', 'media.variants'];

    /**
     * Açık etkinlikler (kayıt gerektirmez; /etkinlikler ve ana sayfa).
     *
     * @return list<EventPublicView>
     */
    public function upcoming(?DateTimeInterface $now = null, ?int $limit = null): array
    {
        $now ??= Carbon::now();
        $query = Event::query()->visible()->open()->upcoming($now)->ordered()->with(self::WITH);

        if ($limit !== null) {
            $query->limit($limit);
        }

        return array_values($query->get()
            ->map(static fn (Event $event): EventPublicView => EventPublicView::fromModel($event, $now))
            ->all());
    }

    /**
     * Tevhidhâne etkinlikleri (kayıt gerektirir; yalnızca doğrulanmış üyelere gösterilir).
     *
     * @return list<EventPublicView>
     */
    public function upcomingTevhidhane(?DateTimeInterface $now = null): array
    {
        $now ??= Carbon::now();

        return array_values(Event::query()
            ->visible()
            ->tevhidhane()
            ->upcoming($now)
            ->ordered()
            ->with(self::WITH)
            ->get()
            ->map(static fn (Event $event): EventPublicView => EventPublicView::fromModel($event, $now))
            ->all());
    }

    public function findVisibleOpen(string $slug): ?Event
    {
        return Event::query()->visible()->open()->withSlug($slug)->with(self::WITH)->first();
    }

    public function findVisibleTevhidhane(string $slug): ?Event
    {
        return Event::query()->visible()->tevhidhane()->withSlug($slug)->with(self::WITH)->first();
    }

    public function findVisible(string $slug): ?Event
    {
        return Event::query()->visible()->withSlug($slug)->with(self::WITH)->first();
    }

    public function forPreview(int $id): ?Event
    {
        return Event::query()->withTrashed()->forPreview($id)->with(self::WITH)->first();
    }

    /**
     * Verilen etkinlikler için üyenin mevcut başvuruları (event_id => EventRegistration).
     *
     * @param  list<int>  $eventIds
     * @return array<int, EventRegistration>
     */
    public function memberRegistrationsForEvents(Member $member, array $eventIds): array
    {
        if ($eventIds === []) {
            return [];
        }

        /** @var array<int, EventRegistration> */
        return EventRegistration::query()
            ->where('member_id', $member->id)
            ->whereIn('event_id', $eventIds)
            ->with('joinPass')
            ->get()
            ->keyBy('event_id')
            ->all();
    }

    public function memberRegistrationForEvent(Member $member, Event $event): ?EventRegistration
    {
        return EventRegistration::query()
            ->forMember($event->id, $member->id)
            ->with('joinPass')
            ->first();
    }

    /**
     * Üyenin /hesabim "Başvurularım" listesi için son başvuruları (etkinliğiyle birlikte).
     *
     * @return Collection<int, EventRegistration>
     */
    public function registrationsForMember(Member $member, int $limit = 50): Collection
    {
        return EventRegistration::query()
            ->where('member_id', $member->id)
            ->whereNull('anonymized_at')
            ->with([
                'event' => static fn ($events) => $events->with(self::WITH),
                'joinPass',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();
    }

    /**
     * Site haritası: yalnızca yaklaşan, görünür AÇIK etkinliklerin adresi ve son güncellemesi.
     * Tevhidhâne etkinlikleri (registration_required = true) sitemap.xml'de yer almaz (#65).
     *
     * @return list<array{path: string, updated_at: DateTimeInterface|null}>
     */
    public function sitemapEntries(?DateTimeInterface $now = null): array
    {
        $entries = [];

        foreach (Event::query()->visible()->open()->upcoming($now)->ordered()->get(['id', 'slug', 'registration_required', 'updated_at']) as $event) {
            $entries[] = ['path' => $event->path(), 'updated_at' => $event->updated_at];
        }

        return $entries;
    }
}
