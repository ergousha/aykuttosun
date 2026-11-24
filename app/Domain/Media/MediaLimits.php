<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Yükleme sınırları (config/media.php). Saf değer nesnesi; FileInspector kullanır.
 */
final readonly class MediaLimits
{
    /**
     * @param  array<string, int>  $maxBytes  tür değeri (image, audio, pdf) → bayt
     */
    public function __construct(
        public array $maxBytes,
        public int $maxPixels,
        public int $maxSide,
    ) {}

    public function maxBytesFor(MediaType $type): int
    {
        return $this->maxBytes[$type->value] ?? 0;
    }

    /**
     * @param  array<array-key, mixed>  $config  config('media')
     */
    public static function fromConfig(array $config): self
    {
        $maxBytes = [];
        $configured = is_array($config['max_bytes'] ?? null) ? $config['max_bytes'] : [];

        foreach (MediaType::cases() as $type) {
            $value = $configured[$type->value] ?? 0;
            $maxBytes[$type->value] = is_numeric($value) ? (int) $value : 0;
        }

        $image = is_array($config['image'] ?? null) ? $config['image'] : [];
        $maxPixels = $image['max_pixels'] ?? 0;
        $maxSide = $image['max_side'] ?? 0;

        return new self(
            $maxBytes,
            is_numeric($maxPixels) ? (int) $maxPixels : 0,
            is_numeric($maxSide) ? (int) $maxSide : 0,
        );
    }
}
