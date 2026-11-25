<?php

declare(strict_types=1);

namespace App\Domain\Legacy;

use App\Domain\Media\MediaType;

/**
 * Medya kütüphanesine aktarılacak tek dosya (TG-DB-12, İG §8 "kapak/PDF'ler ve kurumsal logolar").
 *
 * Kaynak ya eski verideki uzak adres ($url; static.wixstatic.com kapak/portre, tefekkurdenizi.com PDF) ya da depodaki
 * dosyadır ($localPath, depo köküne göre: public/brand/png/…, public/icons/…). Uzak dosya, aktarım dizininde
 * $fileName adıyla aranır; yoksa yalnızca --indir ile indirilir (docs/kararlar.md K-D4-04).
 */
final readonly class LegacyMediaItem
{
    public function __construct(
        public string $key,
        public MediaType $type,
        public string $fileName,
        public string $originalName,
        public string $title,
        public ?string $alt = null,
        public ?string $url = null,
        public ?string $localPath = null,
    ) {}

    public function isRemote(): bool
    {
        return $this->url !== null;
    }

    public function host(): ?string
    {
        if ($this->url === null) {
            return null;
        }

        $host = parse_url($this->url, PHP_URL_HOST);

        return is_string($host) ? strtolower($host) : null;
    }

    /**
     * Kaynağın kimliği (adres veya depo yolu). Aktarım kaydında tutulur: değişirse dosya yeniden aktarılır.
     */
    public function source(): string
    {
        return $this->url ?? 'depo:'.$this->localPath;
    }
}
