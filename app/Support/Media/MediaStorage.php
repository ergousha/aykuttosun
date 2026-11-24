<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Models\Media;
use Illuminate\Contracts\Filesystem\Filesystem;
use Illuminate\Filesystem\FilesystemManager;
use RuntimeException;

/**
 * Medya dosyalarının diskleri: yayımlanan dosyalar `media` diskinde (public/media), işlenmeyi bekleyen
 * yüklemeler özel `local` diskinde (storage/app/private/media-incoming).
 */
final readonly class MediaStorage
{
    public function __construct(private FilesystemManager $filesystems) {}

    public function published(?string $disk = null): Filesystem
    {
        return $this->filesystems->disk($disk ?? Media::disk());
    }

    public function incoming(): Filesystem
    {
        $disk = config('media.incoming_disk');

        return $this->filesystems->disk(is_string($disk) && $disk !== '' ? $disk : 'local');
    }

    public function incomingPath(Media $media): string
    {
        $directory = config('media.incoming_directory');
        $directory = is_string($directory) && $directory !== '' ? $directory : 'media-incoming';

        return $directory.'/'.pathinfo($media->path, PATHINFO_FILENAME);
    }

    /**
     * Yüklenen dosyayı işlenene kadar özel diske koyar.
     */
    public function stage(Media $media, string $sourcePath): void
    {
        $stream = @fopen($sourcePath, 'rb');

        if ($stream === false) {
            throw new RuntimeException('Yüklenen dosya okunamadı.');
        }

        try {
            if (! $this->incoming()->writeStream($this->incomingPath($media), $stream)) {
                throw new RuntimeException('Yüklenen dosya kaydedilemedi.');
            }
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }
    }

    /**
     * Bekleyen dosyanın yerel yolu (işleme için); yoksa null.
     */
    public function stagedFile(Media $media): ?string
    {
        $path = $this->incomingPath($media);

        return $this->incoming()->exists($path) ? $this->incoming()->path($path) : null;
    }

    public function deleteIncoming(Media $media): void
    {
        $this->incoming()->delete($this->incomingPath($media));
    }

    /**
     * @param  list<string>  $paths
     */
    public function delete(string $disk, array $paths): void
    {
        $paths = array_values(array_filter($paths, static fn (string $path): bool => $path !== ''));

        if ($paths !== []) {
            $this->published($disk)->delete($paths);
        }
    }
}
