<?php

declare(strict_types=1);

namespace App\Support\Site;

/**
 * Depodaki marka dosyaları (public/brand: Aykut Tosun logo varyasyonları; public/icons: uygulama simgeleri,
 * Tefekkür Denizi logoları, paylaşım görseli). Ayarlar ekranındaki logo seçimleri bu listeden yapılır.
 *
 * TODO(entegrasyon): Medya kütüphanesi (B2) birleştiğinde logo alanları MediaPicker'a çevrilmeli; o zaman
 * ayarda medya adresi saklanır ve bu liste yalnızca varsayılanlar için kalır.
 */
final class BrandAssets
{
    private const array DIRECTORIES = ['brand/svg' => 'svg', 'brand/png' => 'png', 'icons' => 'png'];

    /**
     * @return array<string, string> adres (/brand/svg/…) → etiket
     */
    public static function options(): array
    {
        $options = [];

        foreach (self::DIRECTORIES as $directory => $extension) {
            $files = glob(public_path($directory.'/*.'.$extension));

            foreach ($files === false ? [] : $files as $file) {
                $options['/'.$directory.'/'.basename($file)] = basename($file).' ('.$directory.')';
            }
        }

        return $options;
    }
}
