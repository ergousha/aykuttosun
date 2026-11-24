<?php

declare(strict_types=1);

namespace App\Domain\Poetry;

/**
 * Eski sitedeki bir şiirin yeni alanlara çevrilmiş hâli (LegacyPoemConverter).
 */
final readonly class LegacyPoem
{
    public function __construct(
        public string $slug,
        public string $title,
        /** Normalleştirilmiş şiir metni (imza hariç). */
        public string $body,
        /** Son kıtadaki imza ("Aykut TOSUN\n16.11.2026"), olduğu gibi; yoksa null. */
        public ?string $signature,
        /** data.js'teki sırası, 1'den. */
        public int $sortOrder,
        /** İmzadaki tarih (Y-m-d); yoksa null. Eski sitede şiirlerin tarih alanı yoktu. */
        public ?string $signatureDate,
    ) {}

    /**
     * Eski gövdenin tamamı (imza dahil) yeni alanlardan: body + boş satır + imza.
     */
    public function fullText(): string
    {
        return $this->signature === null ? $this->body : $this->body."\n\n".$this->signature;
    }
}
