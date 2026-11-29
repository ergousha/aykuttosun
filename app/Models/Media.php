<?php

declare(strict_types=1);

namespace App\Models;

use App\Domain\Media\FileSize;
use App\Domain\Media\MediaFormat;
use App\Domain\Media\MediaInUse;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Media\Srcset;
use App\Models\Concerns\Auditable;
use App\Models\Concerns\TracksAuthors;
use App\Support\Media\MediaStorage;
use App\Support\PageCache\PageCache;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

/**
 * Medya kütüphanesindeki dosya (TG-APP-19, TG-SEC-11, TG-SEC-12, docs/uygulama-plani.md §3).
 *
 * - Yükleme: App\Support\Media\MediaUploader (dosya içerikten denetlenir, rastgele adla saklanır).
 * - Dosya yalnızca status = ready iken public/media altında yayımlanmıştır; url() aksi hâlde null döner.
 * - İçeriğe bağlama: içerik modelinde App\Models\Concerns\HasMedia (mediables, rol + sıra).
 * - Kullanımdaki medya silinemez (MediaInUse). Silme soft delete'tir; dosyalar kalıcı silmede kaldırılır.
 * - Yayındaki içerikte kullanılan medya kaydedilince/silinince tam sayfa önbelleği geçersizleşir.
 *
 * @property int $id
 * @property MediaType $type
 * @property MediaStatus $status
 * @property string $disk
 * @property string $path
 * @property string $mime_type
 * @property string $original_name
 * @property int $size
 * @property string|null $checksum
 * @property int|null $width
 * @property int|null $height
 * @property int|null $duration
 * @property int|null $page_count
 * @property string|null $title
 * @property string|null $alt
 * @property string|null $credit
 * @property string|null $processing_error
 * @property CarbonImmutable|null $processed_at
 * @property int|null $created_by
 * @property int|null $updated_by
 * @property CarbonImmutable|null $created_at
 * @property CarbonImmutable|null $deleted_at
 * @property-read Collection<int, MediaVariant> $variants
 * @property-read Collection<int, Mediable> $usages
 * @property-read Mediable|null $pivot
 */
#[Fillable(['title', 'alt', 'credit'])]
#[Table(name: 'media')]
class Media extends Model
{
    use Auditable;
    use SoftDeletes;
    use TracksAuthors;

    /**
     * Kalıcı silmede kaldırılacak dosyalar (forceDeleting → forceDeleted arasında).
     *
     * @var list<string>
     */
    private array $pendingFileDeletes = [];

    public static function disk(): string
    {
        $disk = config('media.disk');

        return is_string($disk) && $disk !== '' ? $disk : 'media';
    }

    protected static function booted(): void
    {
        static::deleting(static function (self $media): void {
            $owners = $media->usageOwners();

            if ($owners->isNotEmpty()) {
                throw MediaInUse::make($media->displayName(), $owners->count());
            }
        });

        static::registerModelEvent('forceDeleting', static function (self $media): void {
            $media->pendingFileDeletes = $media->filePaths();
        });

        static::registerModelEvent('forceDeleted', static function (self $media): void {
            app(MediaStorage::class)->delete($media->disk, $media->pendingFileDeletes);
            app(MediaStorage::class)->deleteIncoming($media);
            $media->pendingFileDeletes = [];
        });

        $bump = static function (self $media): void {
            if ($media->isUsedByVisibleContent()) {
                PageCache::bump();
            }
        };

        static::saved($bump);
        static::registerModelEvent('restored', $bump);
    }

    /**
     * @return HasMany<MediaVariant, $this>
     */
    public function variants(): HasMany
    {
        return $this->hasMany(MediaVariant::class)->orderBy('width');
    }

    /**
     * Bu dosyanın içeriklere bağları ("bu dosya nerede kullanılıyor").
     *
     * @return HasMany<Mediable, $this>
     */
    public function usages(): HasMany
    {
        return $this->hasMany(Mediable::class)->orderBy('id');
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ofType(Builder $query, MediaType $type): void
    {
        $query->where($this->qualifyColumn('type'), $type->value);
    }

    /**
     * @param  Builder<self>  $query
     */
    #[Scope]
    protected function ready(Builder $query): void
    {
        $query->where($this->qualifyColumn('status'), MediaStatus::Ready->value);
    }

    public function isReady(): bool
    {
        return $this->status === MediaStatus::Ready;
    }

    public function isImage(): bool
    {
        return $this->type === MediaType::Image;
    }

    public function isAudio(): bool
    {
        return $this->type === MediaType::Audio;
    }

    public function isPdf(): bool
    {
        return $this->type === MediaType::Pdf;
    }

    public function format(): ?MediaFormat
    {
        return MediaFormat::fromDetectedMime($this->mime_type);
    }

    /**
     * Panelde ve listelerde gösterilen ad: başlık, yoksa özgün dosya adı.
     */
    public function displayName(): string
    {
        $title = trim((string) $this->title);

        return $title !== '' ? $title : $this->original_name;
    }

    /**
     * Yayımlanmış dosyanın adresi (/media/ab/cd/….jpg). İşlenmemiş veya hatalı dosyada null.
     */
    public function url(): ?string
    {
        return $this->isReady() ? Storage::disk($this->disk)->url($this->path) : null;
    }

    /**
     * WebP varyantlarının srcset değeri (görsel değilse veya hazır değilse boş).
     */
    public function webpSrcset(): string
    {
        if (! $this->isReady() || ! $this->isImage()) {
            return '';
        }

        return Srcset::build($this->variants
            ->filter(fn (MediaVariant $variant): bool => $variant->format === MediaFormat::Webp)
            ->map(fn (MediaVariant $variant): array => [
                'url' => Storage::disk($this->disk)->url($variant->path),
                'width' => $variant->width,
            ]));
    }

    /**
     * En küçük varyant (panel küçük resimleri). Varyant yoksa ana dosya.
     */
    public function thumbnailUrl(int $minWidth = 320): ?string
    {
        if (! $this->isReady() || ! $this->isImage()) {
            return null;
        }

        $variant = $this->variants->first(fn (MediaVariant $variant): bool => $variant->width >= $minWidth)
            ?? $this->variants->last();

        return $variant instanceof MediaVariant ? Storage::disk($this->disk)->url($variant->path) : $this->url();
    }

    public function humanSize(): string
    {
        return FileSize::human($this->size);
    }

    public function humanDuration(): ?string
    {
        return $this->duration === null ? null : FileSize::duration($this->duration);
    }

    /**
     * Bu dosyayı kullanan içerikler (çöp kutusundakiler dahil; sahibi artık olmayan bağlar hariç).
     *
     * @return Collection<int, Model>
     */
    public function usageOwners(): Collection
    {
        if (! $this->exists) {
            return new Collection;
        }

        /** @var Collection<int, Model> $owners */
        $owners = new Collection;

        foreach ($this->usages()->get() as $usage) {
            $owner = $usage->owner();

            if ($owner instanceof Model) {
                $owners->push($owner);
            }
        }

        return $owners->unique(fn (Model $owner): string => $owner::class.'#'.$owner->getKey())->values();
    }

    public function isInUse(): bool
    {
        return $this->usageOwners()->isNotEmpty();
    }

    /**
     * Ziyaretçiye görünen bir içerikte kullanılıyor mu? Yayın durumu olmayan sahipler (ör. sabit kayıtlar)
     * görünür sayılır; çöp kutusundakiler sayılmaz.
     */
    public function isUsedByVisibleContent(): bool
    {
        foreach ($this->usageOwners() as $owner) {
            if (method_exists($owner, 'trashed') && $owner->trashed()) {
                continue;
            }

            if (! method_exists($owner, 'isVisible') || $owner->isVisible() === true) {
                return true;
            }
        }

        return false;
    }

    /**
     * Diskteki tüm dosyalar (ana dosya + varyantlar).
     *
     * @return list<string>
     */
    public function filePaths(): array
    {
        $paths = [$this->path];

        foreach ($this->variants()->pluck('path') as $path) {
            if (is_string($path)) {
                $paths[] = $path;
            }
        }

        return $paths;
    }

    /**
     * @return list<string>
     */
    protected function auditExcluded(): array
    {
        return [
            'updated_at', 'created_at', 'deleted_at', 'updated_by',
            'status', 'processed_at', 'processing_error', 'size', 'width', 'height', 'duration', 'page_count',
            'path', 'mime_type', 'checksum',
        ];
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => MediaType::class,
            'status' => MediaStatus::class,
            'size' => 'integer',
            'width' => 'integer',
            'height' => 'integer',
            'duration' => 'integer',
            'page_count' => 'integer',
            'processed_at' => 'immutable_datetime',
            'created_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }
}
