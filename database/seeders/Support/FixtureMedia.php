<?php

declare(strict_types=1);

namespace Database\Seeders\Support;

use App\Domain\Media\MediaType;
use App\Models\Media;
use App\Support\Media\MediaUploader;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;

/**
 * Modül tohumları için örnek medya (K-C0-06). Depodaki küçük örnek dosyaları (fixtures/) MediaUploader ile
 * medya kütüphanesine yükler (aynı denetim ve işleme); dosya zaten yüklüyse (aynı SHA-256) var olan kaydı
 * döndürür, ikinci çalıştırmada kopya üretmez.
 *
 *     $article->syncMedia(MediaRole::Audio, FixtureMedia::audio());               // 1,5 sn sessiz MP3
 *     $article->syncMedia(MediaRole::Pdf, FixtureMedia::pdf());                   // 2 sayfa, Türkçe metinli PDF
 *     $article->syncMedia(MediaRole::Cover, FixtureMedia::image(title: 'Kapak')); // 640×400 JPEG
 *
 * Örnek dosya üretimde hiç yüklenmez ve test ortamında gerçek public/media dizinine yazılmaz: bu durumlarda
 * null döner (testler Storage::fake('media') ile sahte disk kurarsa yükler). syncMedia(rol, null) bağı
 * temizlediği için tohum null'u ayrıca denetlemeden kullanabilir.
 */
final class FixtureMedia
{
    public const string DIRECTORY = __DIR__.'/fixtures';

    public static function audio(string $key = 'sessiz', ?string $title = null): ?Media
    {
        return self::load($key.'.mp3', MediaType::Audio, $title ?? 'Örnek ses kaydı');
    }

    public static function pdf(string $key = 'ornek-makale', ?string $title = null): ?Media
    {
        return self::load($key.'.pdf', MediaType::Pdf, $title ?? 'Örnek PDF');
    }

    public static function image(string $key = 'kapak', ?string $title = null, ?string $alt = null): ?Media
    {
        return self::load($key.'.jpg', MediaType::Image, $title ?? 'Örnek kapak görseli', $alt ?? 'Lacivert zemin üzerinde altın renkli hilal');
    }

    public static function path(string $file): string
    {
        $path = self::DIRECTORY.'/'.basename($file);

        if (! is_file($path)) {
            throw new InvalidArgumentException('Örnek medya dosyası yok: '.$file);
        }

        return $path;
    }

    /**
     * Örnek dosya yüklenebilir mi? Üretimde hayır; test ortamında yalnızca medya diski sahteyse.
     */
    public static function available(): bool
    {
        if (app()->isProduction()) {
            return false;
        }

        if (! app()->environment('testing')) {
            return true;
        }

        return ! str_starts_with(rtrim(Storage::disk(Media::disk())->path(''), '/'), rtrim(public_path('media'), '/'));
    }

    private static function load(string $file, MediaType $type, string $title, ?string $alt = null): ?Media
    {
        $path = self::path($file);

        if (! self::available()) {
            return null;
        }

        $existing = Media::query()
            ->where('checksum', hash_file('sha256', $path))
            ->where('type', $type->value)
            ->oldest('id')
            ->first();

        if ($existing instanceof Media) {
            return $existing;
        }

        return app(MediaUploader::class)->upload($path, $file, ['title' => $title, 'alt' => $alt], $type);
    }
}
