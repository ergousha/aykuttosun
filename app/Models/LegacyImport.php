<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Legacy\LegacyType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * Eski site verisinden aktarılmış bir öğenin kaydı (TG-DB-12; docs/kararlar.md K-D4-02): tür + kalıcı anahtar →
 * hedef kayıt, kaynak ve hedef özetleri. Yalnızca aktarım yazar (App\Support\Legacy\ImportLedger); panelde ekranı
 * yoktur.
 *
 * @property int $id
 * @property LegacyType $type
 * @property string $legacy_key
 * @property string|null $target_type
 * @property int|null $target_id
 * @property string $source_hash
 * @property string|null $target_hash
 * @property array<string, mixed>|null $meta
 * @property Carbon $imported_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 */
#[Fillable(['type', 'legacy_key', 'target_type', 'target_id', 'source_hash', 'target_hash', 'meta', 'imported_at'])]
class LegacyImport extends Model
{
    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => LegacyType::class,
            'target_id' => 'integer',
            'meta' => 'array',
            'imported_at' => 'datetime',
        ];
    }
}
