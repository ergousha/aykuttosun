<?php

declare(strict_types=1);

namespace App\Domain\DailyWisdom;

/**
 * Takvim çözümleyicisi (TG-APP-06, TG §9.3 "takvim çözümleyici"): bir İstanbul gününde ana sayfada ne
 * gösterileceğini belirler. Yedek sırası (docs/kararlar.md K-C1-02):
 *
 *   Âyet ve hadis: 1) o güne atanmış görünen kayıt → 2) takvimde o günden önceki en yakın görünen atama
 *                  (editör her gün girmek zorunda değil; son seçim yenisi gelene kadar kalır) → 3) en son
 *                  yayımlanan kayıt → 4) yok (bölüm gizlenir).
 *   Söz:           1) o güne atanmış görünen söz → 2) yayımlanmış sözler havuzundan DailySayingPicker ile
 *                  günün tohumuyla seçilen söz (İG: "her gün farklı bir söz") → 3) yok.
 *
 * Atanmış kayıt taslağa alınmış, zamanlanmış (henüz görünmüyor) veya çöp kutusundaysa atama yok sayılır.
 */
final readonly class CalendarResolver
{
    public function __construct(private WisdomSource $source) {}

    public function resolve(string $date): ResolvedWisdom
    {
        return new ResolvedWisdom(
            $date,
            $this->scripture(WisdomKind::Verse, $date),
            $this->scripture(WisdomKind::Hadith, $date),
            $this->saying($date),
        );
    }

    public function scripture(WisdomKind $kind, string $date): ?WisdomPick
    {
        $assigned = $this->source->assigned($kind, $date);

        if ($assigned !== null) {
            return new WisdomPick($assigned, WisdomOrigin::Assigned);
        }

        $earlier = $this->source->latestAssignedBefore($kind, $date);

        if ($earlier !== null) {
            return new WisdomPick($earlier, WisdomOrigin::Earlier);
        }

        $latest = $this->source->latestPublished($kind);

        return $latest === null ? null : new WisdomPick($latest, WisdomOrigin::Latest);
    }

    public function saying(string $date): ?WisdomPick
    {
        $assigned = $this->source->assigned(WisdomKind::Saying, $date);

        if ($assigned !== null) {
            return new WisdomPick($assigned, WisdomOrigin::Assigned);
        }

        $picked = DailySayingPicker::pick($date, $this->source->pool(WisdomKind::Saying));

        return $picked === null ? null : new WisdomPick($picked, WisdomOrigin::Pool);
    }
}
