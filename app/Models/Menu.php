<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Site\MenuLocation;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\BumpsPageCache;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * Bir menü konumunun (MenuLocation) menüsü. Kaydedilince tam sayfa önbelleği geçersizleşir (TG-APP-24).
 *
 * @property int $id
 * @property MenuLocation $location
 * @property string $name
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['location', 'name'])]
class Menu extends Model
{
    use Auditable;
    use BumpsPageCache;

    /**
     * Tüm öğeler (alt öğeler dahil), sırasıyla.
     *
     * @return HasMany<MenuItem, $this>
     */
    public function items(): HasMany
    {
        return $this->hasMany(MenuItem::class)->orderBy('sort_order')->orderBy('id');
    }

    /**
     * Yalnızca üst düzey öğeler (panelde iç içe düzenleme için).
     *
     * @return HasMany<MenuItem, $this>
     */
    public function rootItems(): HasMany
    {
        return $this->hasMany(MenuItem::class)->whereNull('parent_id')->orderBy('sort_order')->orderBy('id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'location' => MenuLocation::class,
        ];
    }
}
