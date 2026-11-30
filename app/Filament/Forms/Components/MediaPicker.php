<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components;

use App\Domain\Media\FileSize;
use App\Domain\Media\MediaFormat;
use App\Domain\Media\MediaRole;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Media\RejectedUpload;
use App\Filament\Resources\Media\MediaResource;
use App\Models\Media;
use App\Rules\AllowedMediaFile;
use App\Support\Media\MediaUploader;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;
use LogicException;

/**
 * İçerik formlarında medya seçici (docs/uygulama-plani.md §3, docs/kararlar.md K-B2-…):
 * kütüphaneden mevcut dosyayı arayıp seçme (rolün türüne göre süzülür, küçük resimli) veya "+" ile
 * yeni dosya yükleme. Değer modelin kolonuna değil, HasMedia üzerinden mediables tablosuna yazılır.
 *
 *   MediaPicker::make('cover')->role(MediaRole::Cover)          // tek görsel
 *   MediaPicker::make('gallery')->role(MediaRole::Image)        // çoklu, sıralı (Image rolü)
 *   MediaPicker::make('audio')->role(MediaRole::Audio)          // "Sesli Dinle" dosyası
 *
 * Modelde App\Models\Concerns\HasMedia olmalıdır. Alan adı serbesttir (kolon değildir).
 */
final class MediaPicker extends Select
{
    private const int RESULT_LIMIT = 50;

    private ?MediaRole $role = null;

    public function role(MediaRole $role): static
    {
        $this->role = $role;
        $this->multiple($role->allowsMultiple());

        return $this;
    }

    public function getRole(): MediaRole
    {
        return $this->role ?? throw new LogicException('MediaPicker için ->role(MediaRole::…) zorunludur.');
    }

    public function getMediaType(): MediaType
    {
        return $this->getRole()->mediaType();
    }

    /**
     * Seçenek etiketi: küçük resim (görselse) + başlık + tür ayrıntısı. Metinler kaçışlanır.
     */
    public static function optionLabel(Media $media): string
    {
        $details = [$media->format()?->label() ?? $media->type->label(), $media->humanSize()];

        if ($media->width !== null && $media->height !== null) {
            $details[] = $media->width.'×'.$media->height;
        }

        if ($media->humanDuration() !== null) {
            $details[] = $media->humanDuration();
        }

        if ($media->status !== MediaStatus::Ready) {
            $details[] = $media->status->label();
        }

        $thumbnail = $media->thumbnailUrl();
        $image = $thumbnail !== null
            ? '<img src="'.e($thumbnail).'" alt="" loading="lazy" style="width:2.5rem;height:2.5rem;object-fit:cover;border-radius:0.25rem;flex:none">'
            : '';

        return '<span style="display:flex;align-items:center;gap:0.5rem">'.$image
            .'<span><span>'.e($media->displayName()).'</span><br><small style="opacity:.7">'.e(implode(' · ', $details)).'</small></span></span>';
    }

    /**
     * İlişkiye yazmadan medya kütüphanesinden görsel seçmek veya yeni görsel yüklemek için bağımsız Select
     * (ör. zengin metin editörü "Görsel" modalı).
     */
    public static function imageSelect(string $name = 'media_id'): Select
    {
        return Select::make($name)
            ->label('Görsel')
            ->native(false)
            ->searchable()
            ->allowHtml()
            ->placeholder('Kütüphaneden görsel seçin veya + ile yeni yükleyin')
            ->searchPrompt('Başlık veya dosya adıyla arayın')
            ->noSearchResultsMessage('Eşleşen görsel yok.')
            ->helperText(self::helpTextFor(MediaType::Image))
            ->options(static fn (): array => self::formatLabels(
                self::queryForType(MediaType::Image)->latest('id')->limit(self::RESULT_LIMIT)->get()->all(),
            ))
            ->getSearchResultsUsing(static fn (?string $search): array => self::formatLabels(
                self::queryForType(MediaType::Image)
                    ->where(static function (Builder $query) use ($search): void {
                        $term = '%'.addcslashes(trim((string) $search), '%_\\').'%';
                        $query->where('title', 'like', $term)->orWhere('original_name', 'like', $term);
                    })
                    ->latest('id')
                    ->limit(self::RESULT_LIMIT)
                    ->get()
                    ->all(),
            ))
            ->getOptionLabelUsing(static fn (mixed $value): ?string => is_numeric($value) && ($media = self::queryForType(MediaType::Image)->find((int) $value)) instanceof Media
                ? self::optionLabel($media)
                : null)
            ->createOptionModalHeading('Yeni görsel yükle')
            ->createOptionForm(static fn (): array => self::uploadFormFor(MediaType::Image))
            ->createOptionUsing(static fn (array $data, MediaUploader $uploader): int => self::storeUploadedOption($data, $uploader, MediaType::Image));
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->label(static fn (MediaPicker $component): ?string => $component->role?->label());
        $this->native(false);
        $this->searchable();
        $this->allowHtml();
        $this->dehydrated(false);
        $this->placeholder('Kütüphaneden seçin veya yeni dosya yükleyin');
        $this->searchPrompt('Başlık veya dosya adıyla arayın');
        $this->noSearchResultsMessage('Bu türde eşleşen dosya yok.');
        $this->helperText(fn (MediaPicker $component): string => $this->helpFor($component->getMediaType()));

        $this->options(fn (MediaPicker $component): array => $this->labels($component->query()->latest('id')->limit(self::RESULT_LIMIT)->get()->all()));

        $this->getSearchResultsUsing(fn (MediaPicker $component, ?string $search): array => $this->labels($component->query()
            ->where(static function (Builder $query) use ($search): void {
                $term = '%'.addcslashes(trim((string) $search), '%_\\').'%';
                $query->where('title', 'like', $term)->orWhere('original_name', 'like', $term);
            })
            ->latest('id')
            ->limit(self::RESULT_LIMIT)
            ->get()
            ->all()));

        $this->getOptionLabelUsing(fn (MediaPicker $component, mixed $value): ?string => ($media = $component->find($value)) instanceof Media
            ? self::optionLabel($media)
            : null);

        $this->getOptionLabelsUsing(fn (MediaPicker $component, array $values): array => $this->labels($component->query()->whereKey(array_values(array_filter($values, is_numeric(...))))->get()->all()));

        $this->loadStateFromRelationshipsUsing(static function (MediaPicker $component, ?Model $record): void {
            if (! $record instanceof Model || ! method_exists($record, 'mediaIdsFor')) {
                return;
            }

            /** @var list<int> $ids */
            $ids = $record->mediaIdsFor($component->getRole());
            $component->state($component->isMultiple() ? array_map(strval(...), $ids) : ($ids[0] ?? null));
        });

        $this->saveRelationshipsUsing(static function (MediaPicker $component, Model $record, mixed $state): void {
            if (! method_exists($record, 'syncMedia')) {
                throw new LogicException($record::class.' modeli HasMedia kullanmalıdır.');
            }

            try {
                $record->syncMedia($component->getRole(), is_array($state) || is_numeric($state) ? $state : null);
            } catch (RejectedUpload $exception) {
                throw ValidationException::withMessages([(string) $component->getStatePath() => $exception->getMessage()]);
            }
        });

        $this->createOptionModalHeading('Yeni dosya yükle');

        $this->createOptionForm(static fn (MediaPicker $component): array => self::uploadFormFor($component->getMediaType()));

        $this->createOptionUsing(static fn (MediaPicker $component, array $data, MediaUploader $uploader): int => self::storeUploadedOption($data, $uploader, $component->getMediaType()));
    }

    /**
     * @return Builder<Media>
     */
    private function query(): Builder
    {
        return self::queryForType($this->getMediaType());
    }

    /**
     * @return Builder<Media>
     */
    private static function queryForType(MediaType $type): Builder
    {
        return Media::query()->ofType($type)->with('variants');
    }

    private function find(mixed $value): ?Media
    {
        return is_numeric($value) ? $this->query()->find((int) $value) : null;
    }

    /**
     * @param  array<int, Media>  $items
     * @return array<int, string>
     */
    private function labels(array $items): array
    {
        return self::formatLabels($items);
    }

    /**
     * @param  array<int, Media>  $items
     * @return array<int, string>
     */
    private static function formatLabels(array $items): array
    {
        $labels = [];

        foreach ($items as $media) {
            $labels[$media->id] = self::optionLabel($media);
        }

        return $labels;
    }

    private function helpFor(MediaType $type): string
    {
        return self::helpTextFor($type);
    }

    private static function helpTextFor(MediaType $type): string
    {
        $max = config('media.max_bytes.'.$type->value);
        $max = FileSize::human(is_numeric($max) ? (int) $max : 0);

        return match ($type) {
            MediaType::Image => 'JPEG, PNG, WebP veya AVIF; en fazla '.$max.'.',
            MediaType::Audio => 'MP3 veya M4A; en fazla '.$max.'.',
            MediaType::Pdf => 'PDF; en fazla '.$max.'.',
        };
    }

    /**
     * @return list<MediaFileUpload|TextInput|Textarea>
     */
    private static function uploadFormFor(MediaType $type): array
    {
        return [
            MediaFileUpload::make('file')
                ->label('Dosya')
                ->helperText(self::helpTextFor($type))
                ->acceptedFileTypes(MediaFormat::acceptedMimeTypes($type))
                ->rules([new AllowedMediaFile($type)])
                ->required(),
            TextInput::make('title')
                ->label('Başlık')
                ->helperText('Boş bırakılırsa dosya adından üretilir.')
                ->maxLength(255),
            Textarea::make('alt')
                ->label('Alternatif metin')
                ->rows(2)
                ->maxLength(500)
                ->visible($type === MediaType::Image),
            TextInput::make('credit')
                ->label('Kaynak / telif')
                ->maxLength(255),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function storeUploadedOption(array $data, MediaUploader $uploader, MediaType $type): int
    {
        abort_unless(MediaResource::canCreate(), 403);

        $file = $data['file'] ?? null;
        $file = is_array($file) ? (array_first($file) ?? null) : $file;

        if (! $file instanceof UploadedFile) {
            throw ValidationException::withMessages(['file' => 'Bir dosya seçin.']);
        }

        try {
            $media = $uploader->uploadFile($file, [
                'title' => is_string($data['title'] ?? null) ? $data['title'] : null,
                'alt' => is_string($data['alt'] ?? null) ? $data['alt'] : null,
                'credit' => is_string($data['credit'] ?? null) ? $data['credit'] : null,
            ], $type);
        } catch (RejectedUpload $exception) {
            throw ValidationException::withMessages(['file' => $exception->getMessage()]);
        }

        return $media->id;
    }
}
