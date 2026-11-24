<?php

declare(strict_types=1);

namespace App\Domain\Site;

use Filament\Support\Contracts\HasLabel;

/**
 * Sitedeki menü konumları (İG 6). Her konumun tek bir menüsü vardır; Blade düzeni menüyü konumuyla çizer.
 */
enum MenuLocation: string implements HasLabel
{
    /** Masaüstü üst menüsü (.desk-nav). */
    case Header = 'header';

    /** Mobil açılır yan menü (.drawer): grup başlıkları ve alt bağlantılar. */
    case Drawer = 'drawer';

    /** Mobil alt hızlı erişim çubuğu (.tabbar): simgeli, en fazla 4 öğe + "Menü" düğmesi. */
    case Tabbar = 'tabbar';

    /** Sayfa altı bağlantıları (.f-links). */
    case Footer = 'footer';

    public function getLabel(): string
    {
        return match ($this) {
            self::Header => 'Masaüstü üst menü',
            self::Drawer => 'Mobil yan menü',
            self::Tabbar => 'Mobil alt çubuk',
            self::Footer => 'Sayfa altı (footer)',
        };
    }

    /**
     * Konum alt öğeleri destekliyor mu? Yalnızca yan menü grup başlığı + alt bağlantı gösterir.
     */
    public function supportsChildren(): bool
    {
        return $this === self::Drawer;
    }

    /**
     * Mobil alt çubukta "Menü" düğmesine yer kalsın diye en fazla 4 öğe gösterilir.
     */
    public function maxItems(): ?int
    {
        return $this === self::Tabbar ? 4 : null;
    }
}
