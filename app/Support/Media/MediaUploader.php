<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Domain\Media\FileInspector;
use App\Domain\Media\InspectedFile;
use App\Domain\Media\MediaPath;
use App\Domain\Media\MediaStatus;
use App\Domain\Media\MediaType;
use App\Domain\Media\RejectedUpload;
use App\Jobs\ProcessMedia;
use App\Models\Media;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;
use Throwable;

/**
 * Medya yükleme girişi (TG-SEC-11, TG-SEC-12). Panel ekranları, MediaPicker ve veri aktarımı (D4) bunu
 * kullanır; yetki denetimi çağıranın işidir (MediaPolicy::create).
 *
 * 1. FileInspector dosyayı içerikten denetler (izinli biçim, boyut, gömülü kod, yapı); reddederse
 *    RejectedUpload fırlatır ve hiçbir şey kaydedilmez.
 * 2. Kayıt Pending durumunda, rastgele adla (ab/cd/<32 hex>.uzantı) oluşturulur; özgün ad yalnızca
 *    original_name kolonundadır. Dosya işlenene kadar özel diskte bekler.
 * 3. Ses dosyaları ve `media.sync_max_bytes` boyutuna kadar olan dosyalar hemen işlenir (işlenemezse
 *    kayıt geri alınır ve RejectedUpload fırlatılır); daha büyükleri ProcessMedia işiyle kuyruğa alınır.
 */
final readonly class MediaUploader
{
    public function __construct(
        private FileInspector $inspector,
        private MediaStorage $storage,
        private MediaProcessor $processor,
    ) {}

    /**
     * @param  array{title?: string|null, alt?: string|null, credit?: string|null}  $attributes
     */
    public function uploadFile(UploadedFile $file, array $attributes = [], ?MediaType $expectedType = null): Media
    {
        $path = $file->getRealPath();

        if ($path === false) {
            throw RejectedUpload::unreadable();
        }

        return $this->upload($path, $file->getClientOriginalName(), $attributes, $expectedType);
    }

    /**
     * @param  array{title?: string|null, alt?: string|null, credit?: string|null}  $attributes
     */
    public function upload(string $path, string $originalName, array $attributes = [], ?MediaType $expectedType = null): Media
    {
        $inspected = $this->inspector->inspect($path);

        if ($expectedType instanceof MediaType && $inspected->type() !== $expectedType) {
            throw RejectedUpload::wrongType($expectedType, $inspected->type());
        }

        $media = $this->createRecord($inspected, $path, $originalName, $attributes);

        try {
            $this->storage->stage($media, $path);
        } catch (Throwable $exception) {
            $media->forceDelete();

            throw $exception;
        }

        if (! $this->shouldProcessNow($inspected)) {
            ProcessMedia::dispatch($media->id)->afterCommit();

            return $media;
        }

        if (! $this->processor->process($media)) {
            $message = $media->processing_error ?? RejectedUpload::invalidImage()->getMessage();
            $media->forceDelete();

            throw new RejectedUpload($message);
        }

        return $media->refresh();
    }

    public function shouldProcessNow(InspectedFile $file): bool
    {
        $limit = config('media.sync_max_bytes');

        return $file->type() === MediaType::Audio || $file->size <= (is_numeric($limit) ? (int) $limit : 0);
    }

    /**
     * @param  array{title?: string|null, alt?: string|null, credit?: string|null}  $attributes
     */
    private function createRecord(InspectedFile $inspected, string $path, string $originalName, array $attributes): Media
    {
        $format = $inspected->type() === MediaType::Image ? $inspected->format->publishedImageFormat() : $inspected->format;
        $originalName = self::cleanName($originalName);
        $title = trim((string) ($attributes['title'] ?? ''));

        $media = new Media([
            'title' => $title !== '' ? $title : self::titleFromName($originalName),
            'alt' => $attributes['alt'] ?? null,
            'credit' => $attributes['credit'] ?? null,
        ]);

        $media->forceFill([
            'type' => $inspected->type(),
            'status' => MediaStatus::Pending,
            'disk' => Media::disk(),
            'path' => MediaPath::generate($format),
            'mime_type' => $format->mimeType(),
            'original_name' => $originalName,
            'size' => $inspected->size,
            'checksum' => hash_file('sha256', $path) ?: null,
            'width' => $inspected->width,
            'height' => $inspected->height,
            'duration' => $inspected->audio?->seconds(),
        ])->save();

        return $media;
    }

    /**
     * Özgün ad yalnızca gösterim içindir: dizin kısmı ve denetim karakterleri atılır.
     */
    public static function cleanName(string $name): string
    {
        $name = str_replace('\\', '/', $name);
        $name = basename($name);
        $name = (string) preg_replace('/[\x00-\x1F\x7F]+/u', '', $name);
        $name = trim(mb_substr($name, 0, 255));

        return $name !== '' ? $name : 'dosya';
    }

    /**
     * "kapak_fotografi-2024.jpg" → "kapak fotografi 2024"
     */
    public static function titleFromName(string $name): string
    {
        $base = pathinfo($name, PATHINFO_FILENAME);
        $title = trim((string) preg_replace('/[\s_\-]+/u', ' ', $base));

        return Str::limit($title !== '' ? $title : $name, 250, '');
    }
}
