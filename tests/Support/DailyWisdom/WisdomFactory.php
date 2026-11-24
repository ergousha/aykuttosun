<?php

declare(strict_types=1);

namespace Tests\Support\DailyWisdom;

use App\Domain\Publishing\ContentStatus;
use App\Models\Hadith;
use App\Models\Saying;
use App\Models\Verse;
use Illuminate\Support\Carbon;

/**
 * Günlük hikmet ve söz testlerinin kayıt üreticisi: varsayılan olarak dün yayımlanmış kayıtlar.
 */
final class WisdomFactory
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function verse(string $text = 'Namazı dosdoğru kılın, zekâtı verin.', string $source = 'Bakara Suresi, 110', array $attributes = []): Verse
    {
        return Verse::query()->create([
            'text' => $text,
            ...Verse::sourceAttributes($source),
            ...self::published(),
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function hadith(string $text = '“Her kim bildiği bir konuda danışılır da onu gizlerse…”', string $source = 'T2649 Tirmizî, İlim, 3', array $attributes = []): Hadith
    {
        return Hadith::query()->create([
            'intro' => 'Ebû Hüreyre’den rivayet edildiğine göre, Resûlullah (sav) şöyle buyurmuştur:',
            'text' => $text,
            'source' => $source,
            ...self::published(),
            ...$attributes,
        ]);
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    public static function saying(string $text = 'Niyet kalbin kıblesidir.', array $attributes = []): Saying
    {
        return Saying::query()->create(['text' => $text, ...self::published(), ...$attributes]);
    }

    /**
     * @return array{status: ContentStatus, published_at: Carbon}
     */
    private static function published(): array
    {
        return ['status' => ContentStatus::Published, 'published_at' => Carbon::now()->subDay()];
    }
}
