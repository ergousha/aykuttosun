<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\DailyWisdom\VerseReference;
use App\Domain\DailyWisdom\WisdomShareText;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Günün âyeti için âyet (C1, İG §4.1). Morph takma adı "ayet" (ContentType::Ayet). Kaynak alanları ayrıdır;
 * görünen kaynak sourceLabel() ("Bakara Sûresi, 255" / "Zümer Sûresi, 39/9").
 *
 * @property int $id
 * @property string $text
 * @property string|null $arabic_text
 * @property string $surah_name
 * @property int|null $surah_number
 * @property string $ayah
 * @property string|null $legacy_source
 * @property string $slug
 * @property int $sort_order
 * @property string|null $search_text
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string $source_label
 */
#[Fillable(['text', 'arabic_text', 'surah_name', 'surah_number', 'ayah', 'legacy_source', 'slug', 'status', 'published_at', 'sort_order'])]
class Verse extends Model
{
    use Auditable;
    use HasPublication;
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    #[\Override]
    protected $attributes = [
        'ayah' => '',
        'sort_order' => 0,
    ];

    /**
     * Eski sitenin ham kaynak dizgisinden ("Bakara Suresi, 110") alanları doldurur; ham dizgi legacy_source'ta
     * kalır (docs/kararlar.md K-C1-04).
     *
     * @return array{surah_name: string, surah_number: int|null, ayah: string, legacy_source: string}
     */
    public static function sourceAttributes(string $legacySource): array
    {
        $reference = VerseReference::parse($legacySource);

        return [
            'surah_name' => $reference->surahName,
            'surah_number' => $reference->surahNumber,
            'ayah' => $reference->ayah,
            'legacy_source' => trim($legacySource),
        ];
    }

    public function reference(): VerseReference
    {
        return new VerseReference($this->surah_name, $this->surah_number, $this->ayah);
    }

    public function shareText(): string
    {
        return WisdomShareText::verse($this->text, $this->source_label, $this->arabic_text);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function sourceLabel(): Attribute
    {
        return Attribute::get(fn (): string => $this->reference()->format());
    }

    public function slugSource(): string
    {
        return 'source_label';
    }

    public function slugFallback(): string
    {
        return 'ayet';
    }

    public function searchableText(): string
    {
        return $this->text."\n".$this->arabic_text."\n".$this->source_label;
    }

    public function mediaOwnerLabel(): string
    {
        return $this->source_label;
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'surah_number' => 'integer',
        ];
    }
}
