<?php

declare(strict_types=1);

namespace App\Domain\Media;

/**
 * Ses dosyasının başlıklarından okunan bilgi. Süre bilinmiyorsa null.
 */
final readonly class AudioInfo
{
    public function __construct(
        public ?float $duration,
        public bool $hasAudio = true,
        public bool $hasVideo = false,
    ) {}

    public function seconds(): ?int
    {
        return $this->duration === null ? null : (int) round($this->duration);
    }
}
