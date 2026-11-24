<?php

declare(strict_types=1);

namespace App\Domain\Blocks;

/**
 * BlockRenderer seçenekleri. Sarmalayıcı (<div class="prose …">) şablona aittir; renderer yalnızca
 * içeriği üretir.
 */
final readonly class RenderOptions
{
    public function __construct(
        /** İlk normal paragrafa eski sitedeki "dropcap" sınıfı (makale ve deneme). */
        public bool $dropcap = false,
        /** H2 başlıklarına eklenecek sınıf (risale okuyucusunda "r-h"). */
        public ?string $headingClass = null,
        /**
         * Dipnot göndermeleri bölüm (H2) içinde çözülür: bölüm bölüm düzenlenen eserde her bölüm [1]'den başlayabilir
         * (FootnoteNumberer, K-CD-01).
         */
        public bool $sectionFootnotes = false,
    ) {}

    /** Makale/deneme okuyucusu: <div class="prose"> + ilk paragrafta büyük harf. */
    public static function article(): self
    {
        return new self(dropcap: true);
    }

    /** Risale okuyucusu: <div class="prose risale"> + bölüm başlıkları "r-h" + bölüm içi dipnotlar. */
    public static function risale(): self
    {
        return new self(headingClass: 'r-h', sectionFootnotes: true);
    }
}
