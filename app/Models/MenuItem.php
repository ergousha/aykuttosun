<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Site\MenuLinkType;
use App\Domain\Site\SiteIcon;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BumpsPageCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Menü öğesi. İki düzeylidir: üst öğe ve alt öğeleri (parent_id). Alt öğenin menu_id'si üst öğeden alınır.
 *
 * @property int $id
 * @property int $menu_id
 * @property int|null $parent_id
 * @property string $label
 * @property MenuLinkType $link_type
 * @property string|null $url
 * @property string|null $route_name
 * @property SiteIcon|null $icon
 * @property list<string>|null $match_paths
 * @property bool $opens_in_new_tab
 * @property bool $is_active
 * @property int $sort_order
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Menu $menu
 * @property-read MenuItem|null $parent
 */
#[Fillable(['menu_id', 'parent_id', 'label', 'link_type', 'url', 'route_name', 'icon', 'match_paths', 'opens_in_new_tab', 'is_active', 'sort_order'])]
class MenuItem extends Model
{
    use Auditable;
    use BumpsPageCache;

    #[\Override]
    protected $attributes = [
        'link_type' => 'url',
        'opens_in_new_tab' => false,
        'is_active' => true,
        'sort_order' => 0,
    ];

    protected static function booted(): void
    {
        // Panelde iç içe tekrarlayıcı alt öğeyi üst öğe üzerinden oluşturur; menü kimliği oradan gelir.
        static::saving(static function (self $item): void {
            if ($item->parent_id !== null) {
                $parentMenuId = self::query()->whereKey($item->parent_id)->value('menu_id');

                if (is_numeric($parentMenuId)) {
                    $item->menu_id = (int) $parentMenuId;
                }
            }
        });

        // Sırası verilmeden eklenen öğe, kardeşlerinin sonuna eklenir.
        static::creating(static function (self $item): void {
            if ($item->sort_order === 0) {
                $max = self::query()->where('menu_id', $item->menu_id)->where('parent_id', $item->parent_id)->max('sort_order');
                $item->sort_order = (is_numeric($max) ? (int) $max : 0) + 1;
            }
        });
    }

    /**
     * @return BelongsTo<Menu, $this>
     */
    public function menu(): BelongsTo
    {
        return $this->belongsTo(Menu::class);
    }

    /**
     * @return BelongsTo<MenuItem, $this>
     */
    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    /**
     * @return HasMany<MenuItem, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'link_type' => MenuLinkType::class,
            'icon' => SiteIcon::class,
            'match_paths' => 'array',
            'opens_in_new_tab' => 'boolean',
            'is_active' => 'boolean',
            'sort_order' => 'integer',
        ];
    }
}
