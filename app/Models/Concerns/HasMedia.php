<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use App\Domain\Blocks\BlockMediaResolver;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaType;
use App\Domain\Media\RejectedUpload;
use App\Models\Media;
use App\Models\Mediable;
use App\Support\PageCache\PageCache;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * İçeriğin medya bağları (mediables; docs/uygulama-plani.md §3, docs/kararlar.md K-B2-…).
 *
 *   $article->syncMedia(MediaRole::Cover, $mediaId);            // tek dosyalık rol
 *   $article->syncMedia(MediaRole::Image, [$id3, $id1, $id2]);  // sıralı çoklu (yalnızca Image)
 *   $article->firstMedia(MediaRole::Audio)?->url();             // yalnızca yayımlanmış (ready) dosya
 *   $article->hasMediaFor(MediaRole::Audio);                    // "Sesli Dinle" gösterilsin mi (TG-APP-21)
 *   Article::query()->with('media.variants')                    // listelerde N+1 olmadan
 *
 * Panelde App\Filament\Forms\Components\MediaPicker bu metotlarla yükler ve kaydeder. Kalıcı silinen içerik
 * bağlarını da siler; çöp kutusundaki içerik bağlarını korur (medya o sırada silinemez).
 */
trait HasMedia
{
    public static function bootHasMedia(): void
    {
        $detach = static function (self $model): void {
            $model->mediaLinks()->delete();
        };

        // Çöp kutusuna atılan içerik bağlarını korur (geri yüklenebilir); kalıcı silmede bağlar silinir.
        if (in_array(SoftDeletes::class, class_uses_recursive(static::class), true)) {
            static::registerModelEvent('forceDeleted', $detach);
        } else {
            static::deleted($detach);
        }

        static::saved(static function (self $model): void {
            $model->syncBlockImages();
        });
    }

    /**
     * Zengin metin bloklarını tutan kolon adı. Tanımlıysa gövdedeki görsel blokları MediaRole::Image ile
     * otomatik senkronize edilir (medya kütüphanesi "nerede kullanılıyor" ve silme koruması).
     */
    protected function blockContentAttribute(): ?string
    {
        return null;
    }

    private function syncBlockImages(): void
    {
        $column = $this->blockContentAttribute();

        if ($column === null) {
            return;
        }

        $ids = BlockMediaResolver::mediaIds($this->getAttribute($column));

        if (! $this->wasChanged($column) && (! $this->wasRecentlyCreated || $ids === [])) {
            return;
        }

        if ($ids === []) {
            if (! $this->wasRecentlyCreated) {
                $this->syncMedia(MediaRole::Image, []);
            }

            return;
        }

        $validIds = Media::query()
            ->ofType(MediaType::Image)
            ->whereKey($ids)
            ->pluck('id')
            ->map(intval(...))
            ->all();

        $ordered = array_values(array_intersect($ids, $validIds));
        $this->syncMedia(MediaRole::Image, $ordered);
    }

    /**
     * Tüm bağlı medya (rol ve sıra pivot'ta). Çöp kutusundaki medya dahil edilmez.
     *
     * @return MorphToMany<Media, $this, Mediable, 'pivot'>
     */
    public function media(): MorphToMany
    {
        return $this->morphToMany(Media::class, 'mediable', 'mediables')
            ->using(Mediable::class)
            ->withPivot(['id', 'role', 'sort_order'])
            ->withTimestamps()
            ->orderByPivot('sort_order')
            ->orderBy('media.id');
    }

    /**
     * @return MorphMany<Mediable, $this>
     */
    public function mediaLinks(): MorphMany
    {
        return $this->morphMany(Mediable::class, 'mediable');
    }

    /**
     * @return MorphToMany<Media, $this, Mediable, 'pivot'>
     */
    public function mediaFor(MediaRole $role): MorphToMany
    {
        return $this->media()->wherePivot('role', $role->value);
    }

    /**
     * Roldeki medya, sırasıyla. `media` ilişkisi yüklüyse sorgu yapılmaz.
     *
     * @return Collection<int, Media>
     */
    public function getMedia(MediaRole $role, bool $readyOnly = false): Collection
    {
        $items = $this->relationLoaded('media')
            ? $this->getRelation('media')->filter(static fn (Media $media): bool => self::pivotRole($media) === $role)->values()
            : $this->mediaFor($role)->get();

        /** @var Collection<int, Media> $items */
        return $readyOnly ? $items->filter(static fn (Media $media): bool => $media->isReady())->values() : $items;
    }

    /**
     * Roldeki ilk yayımlanmış (ready) medya. Ziyaretçi şablonları bunu kullanır.
     */
    public function firstMedia(MediaRole $role): ?Media
    {
        return $this->getMedia($role, readyOnly: true)->first();
    }

    /**
     * Rolde yayımlanmış bir dosya var mı? Yoksa ilgili işaretleme (ör. ses oynatıcı) hiç üretilmez.
     */
    public function hasMediaFor(MediaRole $role): bool
    {
        return $this->firstMedia($role) instanceof Media;
    }

    /**
     * Roldeki medya kimlikleri, sırasıyla (panel formu).
     *
     * @return list<int>
     */
    public function mediaIdsFor(MediaRole $role): array
    {
        return array_values(array_map(intval(...), $this->mediaFor($role)->pluck('media.id')->all()));
    }

    /**
     * Roldeki bağları verilen listeyle değiştirir (sıra = listedeki sıra). Tek dosyalık rollerde yalnızca
     * ilk öğe kullanılır. Dosya türü rolle uyuşmazsa RejectedUpload fırlatır.
     *
     * @param  Media|int|iterable<Media|int|string>|string|null  $media
     */
    public function syncMedia(MediaRole $role, Media|int|string|iterable|null $media): void
    {
        $ids = self::normalizeMediaIds($media);

        if (! $role->allowsMultiple()) {
            $ids = array_slice($ids, 0, 1);
        }

        $found = Media::query()->whereKey($ids)->get()->keyBy('id');

        foreach ($ids as $id) {
            $item = $found->get($id);

            if (! $item instanceof Media) {
                throw new RejectedUpload('Seçilen medya bulunamadı (silinmiş olabilir).');
            }

            if ($item->type !== $role->mediaType()) {
                throw RejectedUpload::wrongType($role->mediaType(), $item->type);
            }
        }

        $current = $this->mediaLinks()->where('role', $role->value)->orderBy('sort_order')->pluck('media_id')
            ->map(intval(...))->all();

        if ($current === $ids) {
            return;
        }

        $this->getConnection()->transaction(function () use ($role, $ids): void {
            $this->mediaLinks()->where('role', $role->value)->delete();

            foreach ($ids as $order => $id) {
                $this->mediaLinks()->create([
                    'media_id' => $id,
                    'role' => $role->value,
                    'sort_order' => $order,
                ]);
            }
        });

        $this->unsetRelation('media');
        PageCache::bump();
    }

    /**
     * Rolün sonuna ekler (zaten bağlıysa bir şey yapmaz).
     */
    public function attachMedia(MediaRole $role, Media|int $media): void
    {
        $id = $media instanceof Media ? $media->id : $media;
        $ids = $this->mediaIdsFor($role);

        if (! in_array($id, $ids, true)) {
            $this->syncMedia($role, $role->allowsMultiple() ? [...$ids, $id] : [$id]);
        }
    }

    public function detachMedia(MediaRole $role, Media|int|null $media = null): void
    {
        if ($media === null) {
            $this->syncMedia($role, []);

            return;
        }

        $id = $media instanceof Media ? $media->id : $media;
        $this->syncMedia($role, array_values(array_filter($this->mediaIdsFor($role), static fn (int $item): bool => $item !== $id)));
    }

    /**
     * Medya kütüphanesinde "nerede kullanılıyor" listesinde gösterilen ad. İçerik modeli değiştirebilir.
     */
    public function mediaOwnerLabel(): string
    {
        foreach (['title', 'name', 'label'] as $attribute) {
            $value = $this->getAttribute($attribute);

            if (is_string($value) && $value !== '') {
                return $value;
            }
        }

        return class_basename($this).' #'.$this->getKey();
    }

    private static function pivotRole(Media $media): ?MediaRole
    {
        $pivot = $media->getRelationValue('pivot');
        $role = $pivot instanceof Mediable ? $pivot->getAttribute('role') : null;

        return $role instanceof MediaRole ? $role : (is_string($role) ? MediaRole::tryFrom($role) : null);
    }

    /**
     * @param  Media|int|iterable<Media|int|string>|string|null  $media
     * @return list<int>
     */
    private static function normalizeMediaIds(Media|int|string|iterable|null $media): array
    {
        if ($media === null || $media === '') {
            return [];
        }

        $items = is_iterable($media) ? $media : [$media];
        $ids = [];

        foreach ($items as $item) {
            $id = $item instanceof Media ? $item->id : (is_numeric($item) ? (int) $item : null);

            if ($id !== null && $id > 0 && ! in_array($id, $ids, true)) {
                $ids[] = $id;
            }
        }

        return $ids;
    }
}
