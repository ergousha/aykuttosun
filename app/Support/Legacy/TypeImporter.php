<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Legacy\LegacyDataset;
use App\Domain\Legacy\LegacyType;

/**
 * Bir türün aktarıcısı: import() yazar (eklenen/güncellenen/değişmeyen/atlanan), verify() yazmadan kaynak ve hedefi
 * karşılaştırır (kaynak/hedef sayısı, içerik ve biçim denetimi). İkisi de sonuçlarını bağlamdaki rapora işler.
 */
interface TypeImporter
{
    public function type(): LegacyType;

    public function import(LegacyDataset $dataset, ImportContext $context): void;

    public function verify(LegacyDataset $dataset, ImportContext $context): void;
}
