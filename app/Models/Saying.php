<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Content\ContentOrder;
use App\Domain\Sayings\SayingText;
use App\Domain\Sayings\SignedQuote;
use App\Domain\Settings\Settings;
use App\Domain\Text\ExcerptGenerator;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\HasMedia;
use App\Models\Concerns\HasPublication;
use App\Models\Concerns\HasRevisions;
use App\Models\Concerns\HasSearchText;
use App\Models\Concerns\HasTurkishSlug;
use App\Models\Concerns\TracksAuthors;
use App\Support\Sayings\SayingDuplicates;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * Aykut Tosun'un hikmetli sözü (C4, İG §4.4). Morph takma adı "soz" (ContentType::Soz); isteğe bağlı ses
 * dosyası (MediaRole::Audio, "Sesli Dinle"). fingerprint mükerrer denetiminde tam eşleşme içindir (TG-APP-11).
 *
 * @property int $id
 * @property string $text
 * @property string $fingerprint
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
#[Fillable(['text', 'slug', 'status', 'published_at', 'sort_order'])]
class Saying extends Model
{
    use Auditable;
    use HasMedia;
    use HasPublication;
    use HasRevisions;
    use HasSearchText;
    use HasTurkishSlug;
    use SoftDeletes;
    use TracksAuthors;

    public const string ORDER_SETTING_KEY = 'sayings.order';

    public const ContentOrder DEFAULT_ORDER = ContentOrder::Date;

    #[\Override]
    protected $attributes = [
        'sort_order' => 0,
    ];

    protected static function booted(): void
    {
        static::saving(static function (self $saying): void {
            $saying->text = SayingText::clean($saying->text);
            $saying->fingerprint = SayingText::fingerprint($saying->text);
        });

        // Aynı istekte mükerrer denetimi güncel havuzu görsün.
        $forgetPool = static function (): void {
            if (app()->resolved(SayingDuplicates::class)) {
                app(SayingDuplicates::class)->forget();
            }
        };
        static::saved($forgetPool);
        static::deleted($forgetPool);

        // Sırası verilmeden eklenen söz listenin sonuna eklenir.
        static::creating(static function (self $saying): void {
            if ($saying->sort_order === 0) {
                $max = self::query()->withTrashed()->max('sort_order');
                $saying->sort_order = (is_numeric($max) ? (int) $max : 0) + 1;
            }
        });
    }

    public static function defaultOrder(): ContentOrder
    {
        return self::DEFAULT_ORDER;
    }

    public static function listOrder(): ContentOrder
    {
        return ContentOrder::fromSetting(self::ORDER_SETTING_KEY, self::defaultOrder());
    }

    public static function setListOrder(ContentOrder $order): void
    {
        app(Settings::class)->set(self::ORDER_SETTING_KEY, $order->value);
    }

    public static function orderSettingKey(): string
    {
        return self::ORDER_SETTING_KEY;
    }

    public function sortTimestamp(): int
    {
        return ($this->published_at ?? $this->created_at)?->getTimestamp() ?? 0;
    }

    /**
     * Liste sırası (ContentOrder; verilmezse ayarlanan varsayılan).
     *
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function siteOrdered(Builder $query, ?ContentOrder $order = null): void
    {
        if (($order ?? self::listOrder()) === ContentOrder::Manual) {
            $query->orderBy($this->qualifyColumn('sort_order'))->orderBy($this->qualifyColumn('id'));

            return;
        }

        $query->orderByRaw('COALESCE(sayings.published_at, sayings.created_at) DESC')
            ->orderByDesc($this->qualifyColumn('sort_order'))
            ->orderByDesc($this->qualifyColumn('id'));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function signedText(): string
    {
        return SignedQuote::make($this->text);
    }

    /**
     * @return Attribute<string, never>
     */
    protected function excerpt(): Attribute
    {
        return Attribute::get(fn (): string => ExcerptGenerator::generate($this->text, 60));
    }

    public function slugSource(): string
    {
        return 'excerpt';
    }

    public function slugFallback(): string
    {
        return 'soz';
    }

    public function searchableText(): string
    {
        return $this->text;
    }

    public function mediaOwnerLabel(): string
    {
        return 'Söz: '.$this->excerpt;
    }
}
