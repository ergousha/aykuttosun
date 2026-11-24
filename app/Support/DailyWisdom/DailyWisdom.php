<?php

declare(strict_types=1);

namespace App\Support\DailyWisdom;

use App\Domain\DailyWisdom\CalendarResolver;
use App\Domain\DailyWisdom\WisdomDate;
use App\Domain\DailyWisdom\WisdomPick;
use App\Models\Hadith;
use App\Models\Saying;
use App\Models\Verse;
use App\Support\PageCache\PageCache;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\Carbon;

/**
 * Günlük hikmetin uygulama girişi (C1, TG-APP-06): bugünün (İstanbul) âyeti, hadisi ve sözü.
 *
 *     app(DailyWisdom::class)->forDate()            // bugün
 *     app(DailyWisdom::class)->forDate('2026-12-01')
 *
 * Ana sayfa tam sayfa önbelleğinde 7 gün durur ama içeriği İstanbul gece yarısında değişir: sayfayı çizen
 * rememberMidnight() sonraki gece yarısını PageCache::bumpAt() ile işler (docs/kararlar.md K-C1-05).
 */
final readonly class DailyWisdom
{
    public function __construct(
        private EloquentWisdomSource $source,
        private Config $config,
    ) {}

    public function timezone(): string
    {
        $timezone = $this->config->get('app.display_timezone');

        return is_string($timezone) && $timezone !== '' ? $timezone : WisdomDate::TIMEZONE;
    }

    public function today(): string
    {
        return WisdomDate::today(Carbon::now(), $this->timezone());
    }

    public function nextMidnight(): CarbonImmutable
    {
        return WisdomDate::nextMidnight(Carbon::now(), $this->timezone());
    }

    public function forDate(?string $date = null): HomeWisdom
    {
        $resolved = new CalendarResolver($this->source)->resolve($date ?? $this->today());

        return new HomeWisdom(
            $resolved,
            $resolved->verse instanceof WisdomPick ? Verse::query()->visible()->find($resolved->verse->id) : null,
            $resolved->hadith instanceof WisdomPick ? Hadith::query()->visible()->find($resolved->hadith->id) : null,
            $resolved->saying instanceof WisdomPick ? Saying::query()->visible()->with('media.variants')->find($resolved->saying->id) : null,
        );
    }

    /**
     * Bugünün içeriğiyle çizilen sayfa, sonraki İstanbul gece yarısında önbellekten düşer.
     */
    public function rememberMidnight(): void
    {
        PageCache::bumpAt($this->nextMidnight());
    }
}
