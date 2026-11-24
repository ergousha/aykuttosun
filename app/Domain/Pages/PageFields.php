<?php

declare(strict_types=1);

namespace App\Domain\Pages;

/**
 * Bir sistem sayfasının yapılandırılmış alanları (pages.fields JSON'unun tipli karşılığı, K-C7-01). fromArray()
 * hoşgörülüdür (eksik/yanlış türde değer boş sayılır); toArray() kaydedilen biçimdir (kırpılmış, boş liste
 * öğeleri atılmış); plainText() aramaya (TG-DB-06) giren metindir.
 */
interface PageFields
{
    /**
     * @param  array<mixed>  $values
     */
    public static function fromArray(array $values): self;

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array;

    public function plainText(): string;
}
