<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\DailyWisdom\WisdomDate;
use App\Domain\DailyWisdom\WisdomKind;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BumpsPageCache;
use App\Models\Concerns\TracksAuthors;
use App\Support\PageCache\PageCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Günlük hikmet takviminin bir günü (C1, İG §4.1 "Günlük İçerik Takvimi"): o İstanbul gününde gösterilecek
 * âyet, hadis ve söz (her biri isteğe bağlı). Ana sayfada ne görüneceğini CalendarResolver belirler.
 *
 * Kaydetme/silme tam sayfa önbelleğini hemen yeniler (BumpsPageCache); ileri bir gün için kaydedilen satır
 * ayrıca o günün İstanbul gece yarısına işlenir (PageCache::bumpAt), böylece günü gelince önbellekli ana sayfa
 * da değişir (docs/kararlar.md K-C1-05).
 *
 * @property int $id
 * @property Carbon $date
 * @property int|null $verse_id
 * @property int|null $hadith_id
 * @property int|null $saying_id
 * @property string|null $note
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Verse|null $verse
 * @property-read Hadith|null $hadith
 * @property-read Saying|null $saying
 */
#[Fillable(['date', 'verse_id', 'hadith_id', 'saying_id', 'note'])]
class DailyWisdomEntry extends Model
{
    use Auditable;
    use BumpsPageCache;
    use TracksAuthors;

    protected static function booted(): void
    {
        static::saved(static function (self $entry): void {
            PageCache::bumpAt(WisdomDate::startOf($entry->dateString()));
        });
    }

    public function dateString(): string
    {
        return $this->date->format(WisdomDate::FORMAT);
    }

    public static function foreignKeyFor(WisdomKind $kind): string
    {
        return match ($kind) {
            WisdomKind::Verse => 'verse_id',
            WisdomKind::Hadith => 'hadith_id',
            WisdomKind::Saying => 'saying_id',
        };
    }

    /**
     * @return BelongsTo<Verse, $this>
     */
    public function verse(): BelongsTo
    {
        return $this->belongsTo(Verse::class);
    }

    /**
     * @return BelongsTo<Hadith, $this>
     */
    public function hadith(): BelongsTo
    {
        return $this->belongsTo(Hadith::class);
    }

    /**
     * @return BelongsTo<Saying, $this>
     */
    public function saying(): BelongsTo
    {
        return $this->belongsTo(Saying::class);
    }

    public function isEmpty(): bool
    {
        return $this->verse_id === null && $this->hadith_id === null && $this->saying_id === null;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'date' => 'date',
        ];
    }
}
