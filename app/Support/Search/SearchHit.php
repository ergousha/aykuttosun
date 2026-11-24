<?php

declare(strict_types=1);

namespace App\Support\Search;

/**
 * Site geneli aramada bir sonuç: başlık, kısa metin ve (sayfası olan türlerde) ziyaretçi adresi. Âyet, hadis ve
 * sözün kendi sayfası yoktur; sonuçta metniyle gösterilir (söz /sozler'e gider).
 */
final readonly class SearchHit
{
    public function __construct(
        public string $title,
        public string $excerpt,
        public ?string $url = null,
    ) {}
}
