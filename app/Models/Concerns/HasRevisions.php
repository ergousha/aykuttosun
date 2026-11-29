<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Models\Revision;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use InvalidArgumentException;

/**
 * Sürüm geçmişi (TG-APP-04): her eklemede ve anlamlı her düzenlemede revisions tablosuna tam anlık görüntü
 * yazılır. restoreRevision() eski içeriği geri koyar ve YENİ bir sürüm oluşturur; eski sürümler değişmez
 * (TG-DB-09).
 *
 * Geri yüklemede yayın durumu, tarih, slug, sıra ve yazar alanları korunur (revisionRestoreExcluded()):
 * eski bir sürüme dönmek içeriği yayından kaldırmaz veya adresini değiştirmez.
 */
trait HasRevisions
{
    private ?Revision $restoringFrom = null;

    public static function bootHasRevisions(): void
    {
        static::created(static function (self $model): void {
            $model->recordRevision(Revision::EVENT_CREATED);
        });

        static::updated(static function (self $model): void {
            if ($model->restoringFrom instanceof Revision || $model->hasRevisionableChanges()) {
                $model->recordRevision($model->restoringFrom instanceof Revision ? Revision::EVENT_RESTORED : Revision::EVENT_UPDATED);
            }
        });
    }

    /**
     * @return MorphMany<Revision, $this>
     */
    public function revisions(): MorphMany
    {
        return $this->morphMany(Revision::class, 'revisionable')->orderBy('version');
    }

    public function latestRevision(): ?Revision
    {
        /** @var Revision|null */
        return $this->revisions()->reorder()->orderByDesc('version')->first();
    }

    /**
     * Verilen sürümün içeriğini geri koyar, kaydeder ve yeni bir "restored" sürümü oluşturur.
     */
    public function restoreRevision(Revision|int $revision): static
    {
        if (is_int($revision)) {
            $revision = $this->revisions()->whereKey($revision)->firstOrFail();
        }

        if ($revision->revisionable_type !== $this->getMorphClass() || (string) $revision->revisionable_id !== (string) $this->getKey()) {
            throw new InvalidArgumentException('Sürüm bu kayda ait değil.');
        }

        $snapshot = Arr::except($revision->snapshot, [...$this->revisionExcluded(), ...$this->revisionRestoreExcluded()]);

        $this->setRawAttributes(array_merge($this->getAttributes(), $snapshot));
        $this->restoringFrom = $revision;

        try {
            if ($this->isDirty()) {
                $this->save();
            } else {
                $this->recordRevision(Revision::EVENT_RESTORED);
            }
        } finally {
            $this->restoringFrom = null;
        }

        return $this;
    }

    /**
     * Bu sürüme dönülürse değişecek alanlar (geri yüklemede korunan alanlar hariç). Panelde "Sürüm geçmişi"
     * listesi (App\Filament\Content\RevisionHistoryAction) bunu gösterir.
     *
     * @return list<string>
     */
    public function revisionChanges(Revision $revision): array
    {
        $current = $this->getAttributes();
        $changes = [];

        foreach (Arr::except($revision->snapshot, [...$this->revisionExcluded(), ...$this->revisionRestoreExcluded()]) as $key => $value) {
            if (self::comparableRevisionValue($value) !== self::comparableRevisionValue($current[$key] ?? null)) {
                $changes[] = (string) $key;
            }
        }

        return $changes;
    }

    /**
     * Anlık görüntüye girmeyen alanlar.
     *
     * @return list<string>
     */
    protected function revisionExcluded(): array
    {
        return [$this->getKeyName(), 'created_at', 'updated_at', 'deleted_at', 'search_text'];
    }

    /**
     * Anlık görüntüde bulunan ama geri yüklemede değişmeyen alanlar.
     *
     * @return list<string>
     */
    protected function revisionRestoreExcluded(): array
    {
        return ['status', 'published_at', 'slug', 'sort_order', 'created_by', 'updated_by'];
    }

    protected function hasRevisionableChanges(): bool
    {
        return array_diff(array_keys($this->getChanges()), $this->revisionExcluded()) !== [];
    }

    protected function recordRevision(string $event): Revision
    {
        $userId = Auth::id();

        $revision = new Revision;
        $revision->forceFill([
            'revisionable_type' => $this->getMorphClass(),
            'revisionable_id' => $this->getKey(),
            'version' => (int) Revision::query()
                ->where('revisionable_type', $this->getMorphClass())
                ->where('revisionable_id', $this->getKey())
                ->max('version') + 1,
            'event' => $event,
            'snapshot' => Arr::except($this->getAttributes(), $this->revisionExcluded()),
            'restored_from_id' => $this->restoringFrom?->id,
            'user_id' => is_numeric($userId) ? (int) $userId : null,
        ]);
        $revision->save();

        return $revision;
    }

    /**
     * Ham değerleri karşılaştırılabilir biçime getirir: sayı/dizgi farkı, null/boş dizgi ve JSON biçimlemesi yok sayılır.
     */
    private static function comparableRevisionValue(mixed $value): mixed
    {
        if ($value === null) {
            return '';
        }

        if (is_string($value) && $value !== '' && in_array($value[0], ['[', '{'], true)) {
            $decoded = json_decode($value, true);

            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        return is_scalar($value) ? (string) $value : $value;
    }
}
