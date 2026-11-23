<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Bir içerik kaydının tam anlık görüntüsü (TG-APP-04). Yalnızca eklenir (TG-DB-09): güncelleme ve silme
 * model düzeyinde engellenir. Kayıtları App\Models\Concerns\HasRevisions oluşturur.
 *
 * @property int $id
 * @property string $revisionable_type
 * @property int $revisionable_id
 * @property int $version
 * @property string $event created | updated | restored
 * @property array<string, mixed> $snapshot
 * @property int|null $restored_from_id
 * @property int|null $user_id
 * @property Carbon|null $created_at
 */
class Revision extends Model
{
    public const string EVENT_CREATED = 'created';

    public const string EVENT_UPDATED = 'updated';

    public const string EVENT_RESTORED = 'restored';

    public const null UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Sürüm kayıtları değiştirilemez (TG-DB-09).');
        });

        static::deleting(static function (): never {
            throw new LogicException('Sürüm kayıtları silinemez (TG-DB-09).');
        });
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function revisionable(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'snapshot' => 'array',
            'version' => 'integer',
        ];
    }
}
