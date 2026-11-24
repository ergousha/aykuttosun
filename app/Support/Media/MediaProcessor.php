<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Domain\Media\MediaFormat;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Media\Mp3Reader;
use App\Domain\Media\Mp4AudioReader;
use App\Domain\Media\RejectedUpload;
use App\Models\Media;
use App\Models\MediaVariant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Throwable;

/**
 * Bekleyen yüklemeyi yayımlar: görseli işler (ImageProcessor), ses ve PDF'i kopyalar; süre ve sayfa
 * sayısını yazar; durumu Ready yapar ve bekleyen dosyayı siler. Hata olursa durum Failed olur.
 * Kuyruk işi (App\Jobs\ProcessMedia) ve küçük dosyalarda MediaUploader doğrudan çağırır.
 */
final readonly class MediaProcessor
{
    public function __construct(
        private MediaStorage $storage,
        private ImageProcessor $images,
        private PdfPageCounter $pdfPages,
    ) {}

    /**
     * @return bool başarılıysa true; hata durumunda medya Failed olarak işaretlenir
     */
    public function process(Media $media): bool
    {
        if ($media->status !== MediaStatus::Pending) {
            return $media->status === MediaStatus::Ready;
        }

        try {
            $source = $this->storage->stagedFile($media) ?? throw new RejectedUpload('Yüklenen dosya bulunamadı; yeniden yükleyin.');
            $format = $media->format() ?? throw RejectedUpload::notAllowed($media->mime_type);

            match ($media->type) {
                MediaType::Image => $this->publishImage($media, $source, $this->sourceFormat($source, $format)),
                MediaType::Audio => $this->publishAudio($media, $source, $format),
                MediaType::Pdf => $this->publishPdf($media, $source),
            };
        } catch (Throwable $exception) {
            Log::warning('Medya işlenemedi', ['media_id' => $media->id, 'exception' => $exception]);
            $this->markFailed($media, $exception instanceof RejectedUpload
                ? $exception->getMessage()
                : 'Dosya işlenemedi; bozuk veya desteklenmeyen bir dosya olabilir.');

            return false;
        }

        $this->storage->deleteIncoming($media);

        return true;
    }

    public function markFailed(Media $media, string $message): void
    {
        $media->forceFill([
            'status' => MediaStatus::Failed,
            'processing_error' => mb_substr($message, 0, 500),
            'processed_at' => Carbon::now(),
        ])->save();
    }

    /**
     * Yayımlanan biçim (ör. AVIF → WebP) kayıtta tutulur; işlenecek kaynak biçim içerikten yeniden bulunur.
     */
    private function sourceFormat(string $source, MediaFormat $fallback): MediaFormat
    {
        $info = @getimagesize($source);
        $mime = is_array($info) ? $info['mime'] : null;

        return is_string($mime) ? (MediaFormat::fromDetectedMime($mime) ?? $fallback) : $fallback;
    }

    private function publishImage(Media $media, string $source, MediaFormat $format): void
    {
        $disk = $this->storage->published($media->disk);
        $result = $this->images->process($source, $format, $media->path, $disk);

        try {
            $media->getConnection()->transaction(function () use ($media, $result): void {
                $media->variants()->delete();

                foreach ($result['variants'] as $variant) {
                    $media->variants()->save(new MediaVariant($variant));
                }

                $this->markReady($media, [
                    'path' => $result['path'],
                    'mime_type' => $result['format']->mimeType(),
                    'width' => $result['width'],
                    'height' => $result['height'],
                    'size' => $result['size'],
                ]);
            });
        } catch (Throwable $exception) {
            $disk->delete([$result['path'], ...array_column($result['variants'], 'path')]);

            throw $exception;
        }
    }

    private function publishAudio(Media $media, string $source, MediaFormat $format): void
    {
        $info = $format === MediaFormat::Mp3 ? Mp3Reader::read($source) : Mp4AudioReader::read($source);
        $this->copy($media, $source);

        $this->markReady($media, [
            'duration' => $info?->seconds(),
            'size' => (int) filesize($source),
        ]);
    }

    private function publishPdf(Media $media, string $source): void
    {
        $pages = $this->pdfPages->count($source);
        $this->copy($media, $source);

        $this->markReady($media, [
            'page_count' => $pages,
            'size' => (int) filesize($source),
        ]);
    }

    private function copy(Media $media, string $source): void
    {
        $stream = @fopen($source, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Yüklenen dosya okunamadı.');
        }

        try {
            $this->storage->published($media->disk)->writeStream($media->path, $stream);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function markReady(Media $media, array $attributes): void
    {
        $media->forceFill([
            ...$attributes,
            'status' => MediaStatus::Ready,
            'processing_error' => null,
            'processed_at' => Carbon::now(),
        ])->save();
    }
}
