<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Legacy\LegacyMediaItem;
use App\Exceptions\OutboundRequestBlocked;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Aktarılacak medya dosyasını diskte bulur (docs/kararlar.md K-D4-04):
 *
 *   - Depodaki dosya (logolar): depo kökündeki yoluyla.
 *   - Uzak dosya: önce aktarım dizininde (varsayılan storage/app/private/aktarim/medya; --medya-dizini) katalogdaki adla
 *     ("risale-1-kapak.png"). Yoksa ve --indir verildiyse Laravel Http istemcisiyle indirilip oraya yazılır; istek dış
 *     HTTP izin listesinden geçer (TG-SEC-16): eski sitenin alan adları kalıcı listeye eklenmedi, aktarım sırasında
 *     .env OUTBOUND_ALLOWLIST_EXTRA ile geçici olarak açılır. İndirme olmadan da çalışır: dosyalar geliştirme
 *     makinesinde `aktar:medya-indir` ile indirilip sunucudaki dizine yüklenebilir.
 *
 * allow_url_fopen kullanılmaz (TG §3.2).
 */
final readonly class LegacyMediaFiles
{
    public const int TIMEOUT_SECONDS = 60;

    public function __construct(private string $directory, private bool $download) {}

    /**
     * @return string dosyanın mutlak yolu
     *
     * @throws RuntimeException dosya yoksa (Türkçe ileti, ne yapılacağıyla)
     */
    public function path(LegacyMediaItem $item): string
    {
        if ($item->localPath !== null) {
            $path = base_path($item->localPath);

            if (! is_file($path)) {
                throw new RuntimeException('Depodaki dosya yok: '.$item->localPath.'.');
            }

            return $path;
        }

        $path = $this->localCopy($item);

        if (is_file($path) && filesize($path) > 0) {
            return $path;
        }

        if (! $this->download) {
            throw new RuntimeException('Dosya aktarım dizininde yok: '.$path.' (kaynak '.$item->url.'). İndirmek için --indir verin ya da dosyayı bu adla dizine koyun.');
        }

        return $this->fetch($item);
    }

    public function localCopy(LegacyMediaItem $item): string
    {
        return rtrim($this->directory, '/').'/'.$item->fileName;
    }

    /**
     * Uzak dosyayı aktarım dizinine indirir (var olan dosyanın üzerine yazar).
     *
     * @throws RuntimeException
     */
    public function fetch(LegacyMediaItem $item): string
    {
        if ($item->url === null) {
            throw new RuntimeException($item->key.': indirilecek adres yok.');
        }

        $target = $this->localCopy($item);
        File::ensureDirectoryExists(dirname($target));

        try {
            $response = Http::timeout(self::TIMEOUT_SECONDS)->accept('*/*')->get($item->url);
        } catch (OutboundRequestBlocked) {
            throw new RuntimeException('İndirme dış HTTP izin listesinde değil: '.$item->host().'. Aktarım süresince .env dosyasına OUTBOUND_ALLOWLIST_EXTRA='.$item->host().' ekleyin (yapılandırma önbelleği varsa php artisan config:cache) ya da dosyayı '.$target.' olarak koyun.');
        } catch (ConnectionException $exception) {
            throw new RuntimeException('İndirilemedi ('.$item->url.'): '.$exception->getMessage(), $exception->getCode(), $exception);
        }

        if (! $response->successful() || $response->body() === '') {
            throw new RuntimeException('İndirilemedi ('.$item->url.'): HTTP '.$response->status().'.');
        }

        try {
            File::put($target.'.part', $response->body());
            File::move($target.'.part', $target);
        } catch (Throwable $exception) {
            throw new RuntimeException('İndirilen dosya yazılamadı ('.$target.'): '.$exception->getMessage(), $exception->getCode(), previous: $exception);
        }

        return $target;
    }
}
