<?php

declare(strict_types=1);

namespace App\Support\Legacy\Importers;

use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyMediaCatalog;
use App\Domain\Legacy\LegacyMediaItem;
use App\Domain\Legacy\LegacyType;
use App\Domain\Media\MediaStatus;
use App\Models\LegacyImport;
use App\Models\Media;
use App\Support\Legacy\ImportContext;
use App\Support\Legacy\LegacyMediaFiles;
use App\Support\Legacy\TypeImporter;
use App\Support\Media\MediaProcessor;
use App\Support\Media\MediaUploader;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Throwable;

/**
 * Eski sitenin dosyaları → medya kütüphanesi (İG §8: risale kapakları ve PDF'leri, makale PDF'i, portre, kurumsal
 * logolar; docs/kararlar.md K-D4-04). Yükleme B2'nin MediaUploader'ıyla (içerik denetimi, WebP varyantları); büyük
 * dosya kuyruğa düşerse aynı süreçte işlenir, rapor dosyanın hazır olduğunu görür. Aynı SHA-256 özetli hazır dosya
 * kütüphanede zaten varsa yenisi yüklenmez, o kullanılır. Kaynak adresi değişirse dosya yeniden aktarılır ve önceki
 * aktarımın bağladığı kayıtlar yeni dosyaya geçer (RecordImporter).
 */
final readonly class MediaImporter implements TypeImporter
{
    public function __construct(private MediaUploader $uploader, private MediaProcessor $processor) {}

    public function type(): LegacyType
    {
        return LegacyType::Media;
    }

    /**
     * @param  list<string>  $brandPatterns
     * @return array<string, LegacyMediaItem>
     */
    public static function catalog(LegacyDataset $dataset, array $brandPatterns = LegacyMediaCatalog::BRAND_PATTERNS): array
    {
        $files = [];

        foreach ($brandPatterns as $pattern) {
            foreach (File::glob(base_path($pattern)) as $path) {
                $files[] = ltrim(substr($path, strlen(base_path())), '/');
            }
        }

        return LegacyMediaCatalog::fromDataset($dataset, $files);
    }

    public function import(LegacyDataset $dataset, ImportContext $context): void
    {
        if (! $context->options->media) {
            return;
        }

        $result = $context->result($this->type());
        $files = new LegacyMediaFiles($context->options->mediaDirectory, $context->options->download);

        foreach (self::catalog($dataset, $context->options->brandPatterns) as $item) {
            $source = hash('sha256', $item->source());
            $entry = $context->ledger->entry($this->type(), $item->key);
            $current = $context->ledger->target($this->type(), $item->key, Media::class);

            if ($current instanceof Media && ! $current->trashed() && $current->isReady() && $entry?->source_hash === $source) {
                $result->unchanged++;

                continue;
            }

            try {
                $path = $files->path($item);
                $checksum = (string) hash_file('sha256', $path);
                $media = Media::query()->where('checksum', $checksum)->ready()->orderBy('id')->first();
                $reused = $media instanceof Media;

                if (! $media instanceof Media) {
                    $media = $this->uploader->upload($path, $item->originalName, ['title' => $item->title, 'alt' => $item->alt], $item->type);

                    if ($media->status === MediaStatus::Pending && ! $this->processor->process($media)) {
                        throw new RuntimeException($media->processing_error ?? 'Dosya işlenemedi.');
                    }
                }

                $context->ledger->record($this->type(), $item->key, $media, $source, $checksum, ['file' => $item->fileName, 'source' => $item->source()]);

                if ($current instanceof Media && $current->id === $media->id) {
                    $result->unchanged++;
                } elseif (! $entry instanceof LegacyImport && ! $reused) {
                    $result->created++;
                } else {
                    $result->updated++;
                }
            } catch (Throwable $exception) {
                $result->fail($item->title.': '.$exception->getMessage());
            }
        }
    }

    public function verify(LegacyDataset $dataset, ImportContext $context): void
    {
        $result = $context->result($this->type());
        $result->source = 0;
        $result->target = 0;
        $result->formatChecked = 0;

        if (! $context->options->media) {
            $result->warn('medya denetlenmedi (--medyasiz).');

            return;
        }

        foreach (self::catalog($dataset, $context->options->brandPatterns) as $item) {
            $result->source++;
            $entry = $context->ledger->entry($this->type(), $item->key);
            $media = $context->ledger->target($this->type(), $item->key, Media::class);

            if (! $media instanceof Media) {
                $result->fail($item->title.': kütüphanede yok.');

                continue;
            }

            if ($media->trashed()) {
                $result->fail($item->title.': çöp kutusunda.');

                continue;
            }

            $result->target++;

            if ($entry?->source_hash !== hash('sha256', $item->source())) {
                $result->fail($item->title.': kaynak adresi değişmiş; yeniden aktarılmalı.');

                continue;
            }

            if (! $media->isReady() || ! Storage::disk($media->disk)->exists($media->path)) {
                $result->fail($item->title.': dosya hazır değil veya diskte yok.');

                continue;
            }

            if ($media->type !== $item->type || $media->checksum !== $entry->target_hash) {
                $result->fail($item->title.': dosya türü veya özeti aktarılanla aynı değil.');

                continue;
            }

            $result->formatChecked++;
        }
    }
}
