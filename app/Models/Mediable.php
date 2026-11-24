<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Media\MediaRole;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\Unguarded;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphPivot;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;

/**
 * İçerik ↔ medya bağı (mediables). HasMedia trait'i yazar; Media::usages() okur.
 *
 * @property int $id
 * @property int $media_id
 * @property string $mediable_type
 * @property int $mediable_id
 * @property MediaRole $role
 * @property int $sort_order
 * @property-read Media|null $media
 */
#[Unguarded]
#[Table(name: 'mediables')]
class Mediable extends MorphPivot
{
    #[\Override]
    public $incrementing = true;

    /**
     * @return BelongsTo<Media, $this>
     */
    public function media(): BelongsTo
    {
        return $this->belongsTo(Media::class);
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function mediable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Bağın sahibi; çöp kutusundaki içerik de döner. Sahip artık yoksa null.
     */
    public function owner(): ?Model
    {
        $class = Relation::getMorphedModel($this->mediable_type) ?? $this->mediable_type;

        if (! class_exists($class) || ! is_subclass_of($class, Model::class)) {
            return null;
        }

        $query = $class::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        return $query->find($this->mediable_id);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => MediaRole::class,
            'sort_order' => 'integer',
        ];
    }
}
