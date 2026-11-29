<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

/**
 * Tek eski adres ve beklenen karşılığı (LegacyUrlMap).
 */
final readonly class LegacyUrl
{
    public function __construct(
        public string $legacyPath,
        public LegacyUrlKind $kind,
        public ?string $target,
        public string $note,
    ) {}

    /**
     * Beklenen yanıt (rapor sütunu).
     */
    public function expectation(): string
    {
        return match ($this->kind) {
            LegacyUrlKind::Page => $this->legacyPath === $this->target ? '200' : '301 → 200',
            LegacyUrlKind::Asset => '200 (statik)',
            LegacyUrlKind::Redirect => '301 → 200 (statik)',
            LegacyUrlKind::Route => '200',
            LegacyUrlKind::Removed => '403/404',
            LegacyUrlKind::Unmapped => '?',
        };
    }
}
