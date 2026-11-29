<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Legacy\LegacyMediaCatalog;
use Carbon\CarbonImmutable;

/**
 * Aktarım seçenekleri (aktar:hepsi; docs/kararlar.md K-D4-03, K-D4-04).
 *
 *   force     panelde düzenlenmiş veya önceden farklı içerikle var olan kaydın, çöp kutusundaki kaydın ve elle
 *             değiştirilmiş medya bağının da üzerine yazılır (--force)
 *   media     false: medya aktarılmaz ve denetlenmez (--medyasiz)
 *   download  aktarım dizininde olmayan uzak dosya indirilir (--indir; dış HTTP izin listesi gerekir)
 *   brandPatterns  kütüphaneye alınacak kurumsal logoların depo köküne göre glob desenleri
 */
final readonly class ImportOptions
{
    /**
     * @param  list<string>  $brandPatterns
     */
    public function __construct(
        public string $mediaDirectory,
        public bool $force = false,
        public bool $media = true,
        public bool $download = false,
        public ?CarbonImmutable $now = null,
        public array $brandPatterns = LegacyMediaCatalog::BRAND_PATTERNS,
    ) {}

    public function now(): CarbonImmutable
    {
        return $this->now ?? CarbonImmutable::now();
    }

    public static function defaultMediaDirectory(): string
    {
        return storage_path('app/private/aktarim/medya');
    }
}
