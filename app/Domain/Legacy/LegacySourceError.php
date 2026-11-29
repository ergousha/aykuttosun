<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use InvalidArgumentException;

/**
 * Eski veri dosyası okunamadı (sözdizimi hatası, beklenen değişken veya alan yok). İleti Türkçedir ve satır/sütun
 * verir; aktarım komutu bunu olduğu gibi gösterir ve hiçbir şey yazmadan çıkar.
 */
final class LegacySourceError extends InvalidArgumentException
{
    public function __construct(string $message, public readonly int $sourceLine = 0, public readonly int $sourceColumn = 0)
    {
        parent::__construct($message);
    }
}
