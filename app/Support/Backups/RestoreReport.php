<?php

declare(strict_types=1);

namespace App\Support\Backups;

/**
 * Geri yükleme sonucu: çalışan SQL ifadesi, açılan medya dosyası ve manifestteki satır sayılarıyla karşılaştırma.
 */
final class RestoreReport
{
    public int $statements = 0;

    public int $mediaFiles = 0;

    public int $mediaBytes = 0;

    /** @var array<string, mixed> */
    public array $manifest = [];

    /** @var array<string, array{expected: int, actual: int}> tablo → beklenen/bulunan (yalnızca farklı olanlar) */
    public array $mismatches = [];

    /** @var array<string, int> tablo → geri yüklenen satır */
    public array $tables = [];

    public function expectedMediaFiles(): int
    {
        return (int) ($this->manifest['media']['count'] ?? 0);
    }

    public function isVerified(): bool
    {
        return $this->mismatches === [] && $this->mediaFiles === $this->expectedMediaFiles();
    }
}
