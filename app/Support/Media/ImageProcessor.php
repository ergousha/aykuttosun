<?php

declare(strict_types=1);

namespace App\Support\Media;

use App\Domain\Media\MediaFormat;
use App\Domain\Media\MediaPath;
use Illuminate\Contracts\Filesystem\Filesystem;
use Imagick;
use Intervention\Image\Drivers\Gd\Driver as GdDriver;
use Intervention\Image\Drivers\Imagick\Driver as ImagickDriver;
use Intervention\Image\Encoders\JpegEncoder;
use Intervention\Image\Encoders\PngEncoder;
use Intervention\Image\Encoders\WebpEncoder;
use Intervention\Image\ImageManager;
use Intervention\Image\Interfaces\EncoderInterface;
use Intervention\Image\Interfaces\ImageInterface;
use RuntimeException;
use Throwable;

/**
 * Görsel işleme (TG-APP-19): yön düzeltme, en büyük genişliğe küçültme, EXIF ve diğer üst verilerin
 * temizlenmesi, genişlik başına WebP varyantları. Imagick (yoksa veya biçimi okuyamazsa GD) kullanılır;
 * harici komut çağrılmaz (TG-ARC-01).
 *
 * Güvenlik: Imagick'e biçim önekiyle okutulur (ör. "JPEG:/yol"), böylece ImageMagick içerikten başka bir
 * kodlayıcı (SVG, MVG, PDF …) seçemez. Dosya FileInspector'dan geçmiş olmalıdır.
 */
final readonly class ImageProcessor
{
    /**
     * @param  list<int>  $widths
     * @param  array{memory: int, map: int}  $imagickLimits
     */
    public function __construct(
        private int $maxWidth,
        private array $widths,
        private int $jpegQuality,
        private int $webpQuality,
        private array $imagickLimits,
        private bool $preferImagick = true,
    ) {}

    public static function fromConfig(): self
    {
        $image = config('media.image');
        $image = is_array($image) ? $image : [];
        $widths = is_array($image['widths'] ?? null) ? array_map(intval(...), array_values($image['widths'])) : [];
        sort($widths);
        $quality = is_array($image['quality'] ?? null) ? $image['quality'] : [];
        $limits = config('media.imagick_limits');
        $limits = is_array($limits) ? $limits : [];
        $driver = config('image.driver');

        return new self(
            maxWidth: is_numeric($image['max_width'] ?? null) ? (int) $image['max_width'] : 2560,
            widths: $widths,
            jpegQuality: is_numeric($quality['jpeg'] ?? null) ? (int) $quality['jpeg'] : 85,
            webpQuality: is_numeric($quality['webp'] ?? null) ? (int) $quality['webp'] : 80,
            imagickLimits: [
                'memory' => is_numeric($limits['memory'] ?? null) ? (int) $limits['memory'] : 192 * 1024 * 1024,
                'map' => is_numeric($limits['map'] ?? null) ? (int) $limits['map'] : 384 * 1024 * 1024,
            ],
            preferImagick: $driver !== 'gd',
        );
    }

    /**
     * Görseli işler ve dosyaları diske yazar. Hata olursa yazdığı dosyaları siler ve fırlatır.
     *
     * @return array{path: string, format: MediaFormat, width: int, height: int, size: int, variants: list<array{format: MediaFormat, width: int, height: int, path: string, size: int}>}
     */
    public function process(string $source, MediaFormat $sourceFormat, string $targetPath, Filesystem $disk): array
    {
        $format = $sourceFormat->publishedImageFormat();
        $targetPath = MediaPath::withFormat($targetPath, $format);
        $written = [];

        try {
            $image = $this->decode($source, $sourceFormat);

            if ($image->isAnimated()) {
                $image->removeAnimation();
            }

            $image->scaleDown($this->maxWidth, $this->maxWidth);

            $main = $image->encode($this->encoder($format))->toString();
            $disk->put($targetPath, $main);
            $written[] = $targetPath;

            $variants = [];
            $current = $image;
            $widths = array_filter($this->widths, fn (int $width): bool => $width > 0 && $width < $image->width());
            $widths = [$image->width(), ...array_reverse(array_values($widths))];

            // Büyükten küçüğe: her varyant bir öncekinden küçültülür (daha hızlı, daha az bellek).
            foreach (array_unique($widths) as $width) {
                $current = (clone $current)->scaleDown($width);
                $path = MediaPath::variant($targetPath, $current->width(), MediaFormat::Webp);
                $encoded = $current->encode(new WebpEncoder(quality: $this->webpQuality, strip: true))->toString();
                $disk->put($path, $encoded);
                $written[] = $path;

                $variants[] = [
                    'format' => MediaFormat::Webp,
                    'width' => $current->width(),
                    'height' => $current->height(),
                    'path' => $path,
                    'size' => strlen($encoded),
                ];
            }

            return [
                'path' => $targetPath,
                'format' => $format,
                'width' => $image->width(),
                'height' => $image->height(),
                'size' => strlen($main),
                'variants' => array_reverse($variants),
            ];
        } catch (Throwable $exception) {
            $disk->delete($written);

            throw $exception;
        }
    }

    private function decode(string $source, MediaFormat $format): ImageInterface
    {
        $options = ['autoOrientation' => true, 'decodeAnimation' => false, 'strip' => true];

        if ($this->preferImagick && extension_loaded('imagick') && Imagick::queryFormats(strtoupper($format->value)) !== []) {
            try {
                $this->limitImagick();
                $native = new Imagick;
                $native->readImage(strtoupper($format->value).':'.$source);

                return ImageManager::usingDriver(new ImagickDriver, ...$options)->decode($native);
            } catch (Throwable) {
                // Ör. Imagick'in AVIF kodlayıcısı yoksa GD ile denenir.
            }
        }

        if (! extension_loaded('gd')) {
            throw new RuntimeException('Görsel işlemek için Imagick veya GD eklentisi gerekir.');
        }

        return ImageManager::usingDriver(new GdDriver, ...$options)->decodePath($source);
    }

    private function encoder(MediaFormat $format): EncoderInterface
    {
        return match ($format) {
            MediaFormat::Png => new PngEncoder(strip: true),
            MediaFormat::Webp => new WebpEncoder(quality: $this->webpQuality, strip: true),
            default => new JpegEncoder(quality: $this->jpegQuality, progressive: true, strip: true),
        };
    }

    private function limitImagick(): void
    {
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MEMORY, $this->imagickLimits['memory']);
        Imagick::setResourceLimit(Imagick::RESOURCETYPE_MAP, $this->imagickLimits['map']);
    }
}
