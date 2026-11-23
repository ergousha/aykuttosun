<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Audit\AuditAction;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use LogicException;

/**
 * Denetim kaydı satırı (TG-SEC-06). Yalnızca eklenir (TG-DB-09): güncelleme ve silme model düzeyinde
 * engellenir. Yazmak için App\Domain\Audit\AuditLogger kullanılır.
 *
 * @property int $id
 * @property int|null $user_id
 * @property string|null $user_name
 * @property AuditAction $action
 * @property string|null $auditable_type
 * @property int|null $auditable_id
 * @property array<string, mixed>|null $summary
 * @property Carbon|null $created_at
 */
class AuditLog extends Model
{
    public const null UPDATED_AT = null;

    protected static function booted(): void
    {
        static::updating(static function (): never {
            throw new LogicException('Denetim kayıtları değiştirilemez (TG-DB-09).');
        });

        static::deleting(static function (): never {
            throw new LogicException('Denetim kayıtları silinemez (TG-DB-09).');
        });
    }

    /**
     * @return MorphTo<Model, $this>
     */
    public function auditable(): MorphTo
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
            'action' => AuditAction::class,
            'summary' => 'array',
        ];
    }
}
