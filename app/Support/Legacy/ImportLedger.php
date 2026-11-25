<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Legacy\LegacyType;
use App\Models\LegacyImport;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Database\Eloquent\SoftDeletingScope;
use Illuminate\Support\Carbon;

/**
 * Aktarım kayıtları (legacy_imports) üzerine ince katman: eski öğe → hedef kayıt (TG-DB-12, K-D4-02).
 */
final class ImportLedger
{
    /** @var array<string, array<string, LegacyImport>> tür → anahtar → kayıt (bir çalıştırma boyunca) */
    private array $entries = [];

    public function entry(LegacyType $type, string $key): ?LegacyImport
    {
        return $this->entries($type)[$key] ?? null;
    }

    /**
     * @return array<string, LegacyImport>
     */
    public function entries(LegacyType $type): array
    {
        if (! isset($this->entries[$type->value])) {
            $this->entries[$type->value] = LegacyImport::query()->where('type', $type->value)->get()->keyBy('legacy_key')->all();
        }

        return $this->entries[$type->value];
    }

    /**
     * Kaydın hedefi (çöp kutusundakiler dahil); hedef kalıcı silinmişse null.
     *
     * @template TModel of Model
     *
     * @param  class-string<TModel>  $class
     * @return TModel|null
     */
    public function target(LegacyType $type, string $key, string $class): ?Model
    {
        $entry = $this->entry($type, $key);

        if ($entry === null || $entry->target_id === null || $entry->target_type !== $class) {
            return null;
        }

        $query = $class::query();

        if (in_array(SoftDeletes::class, class_uses_recursive($class), true)) {
            $query->withoutGlobalScope(SoftDeletingScope::class);
        }

        /** @var TModel|null */
        return $query->find($entry->target_id);
    }

    public function targetId(LegacyType $type, string $key): ?int
    {
        return $this->entry($type, $key)?->target_id;
    }

    /**
     * @param  array<string, mixed>|null  $meta
     */
    public function record(LegacyType $type, string $key, ?Model $target, string $sourceHash, ?string $targetHash, ?array $meta = null): LegacyImport
    {
        $entry = LegacyImport::query()->updateOrCreate(
            ['type' => $type->value, 'legacy_key' => $key],
            [
                'target_type' => $target instanceof Model ? $target::class : null,
                'target_id' => $target?->getKey(),
                'source_hash' => $sourceHash,
                'target_hash' => $targetHash,
                'meta' => $meta,
                'imported_at' => Carbon::now(),
            ],
        );

        $this->entries($type);
        $this->entries[$type->value][$key] = $entry;

        return $entry;
    }

    public function forget(): void
    {
        $this->entries = [];
    }
}
