<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Access\RoleName;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * @property int $id
 * @property RoleName $name
 * @property string $label
 */
#[Fillable(['name', 'label'])]
class Role extends Model
{
    /**
     * @return HasMany<User, $this>
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class);
    }

    public static function idFor(RoleName $name): int
    {
        /** @var self $role */
        $role = static::query()->where('name', $name->value)->firstOrFail();

        return $role->id;
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function named(Builder $query, RoleName $name): void
    {
        $query->where('name', $name->value);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'name' => RoleName::class,
        ];
    }
}
