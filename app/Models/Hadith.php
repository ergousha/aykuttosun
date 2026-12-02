<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\DailyWisdom\WisdomShareText;
use App\Domain\Text\ExcerptGenerator;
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
 * Günün hadîs-i şerîfi için hadis (C1, İG §4.1): isteğe bağlı giriş/râvi cümlesi, metin, kaynak. Morph takma
 * adı "hadis" (ContentType::Hadis).
 *
 * @property int $id
 * @property string|null $intro
 * @property string $text
 * @property string $source
 * @property string $slug
 * @property int $sort_order
 * @property string|null $search_text
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property Carbon|null $deleted_at
 * @property-read string $excerpt
 */
#[Fillable(['intro', 'text', 'source', 'slug', 'status', 'published_at', 'sort_order'])]
class Hadith extends Model
{
    use Auditable;
    use HasPublication;
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    /** Ana sayfada giriş cümlesinin en çok uzunluğu (eski site: excerpt(giris, 150)). */
    public const int INTRO_LENGTH = 150;

    #[\Override]
    protected $attributes = [
        'source' => '',
        'sort_order' => 0,
    ];

    public function introExcerpt(): string
    {
        return ExcerptGenerator::generate((string) $this->intro, self::INTRO_LENGTH);
    }

    public function shareText(): string
    {
        return WisdomShareText::hadith($this->text, $this->source, $this->introExcerpt());
    }

    /**
     * @return Attribute<string, never>
     */
    protected function excerpt(): Attribute
    {
        return Attribute::get(fn (): string => ExcerptGenerator::generate($this->text, 80));
    }

    public function slugSource(): string
    {
        return 'excerpt';
    }

    public function slugFallback(): string
    {
        return 'hadis';
    }

    public function searchableText(): string
    {
        return $this->intro."\n".$this->text."\n".$this->source;
    }
}
