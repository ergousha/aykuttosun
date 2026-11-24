<?php

declare(strict_types=1);

namespace App\Filament\Forms\Components;

use Closure;
use Filament\Forms\Components\FileUpload;
use Illuminate\Contracts\Support\Arrayable;

/**
 * Medya yükleme alanı (sürükle-bırak, FilePond). Kabul edilen türler yalnızca tarayıcıdaki seçimi süzer;
 * Filament'in `mimetypes` doğrulaması eklenmez. Asıl denetim sunucuda App\Domain\Media\FileInspector'dadır
 * (TG-SEC-11): çoklu yüklemede geçerli dosyalar kaydedilir, reddedilenler dosya başına Türkçe gerekçeyle
 * bildirilir (bir dosya yüzünden bütün yükleme düşmez).
 */
final class MediaFileUpload extends FileUpload
{
    /**
     * @param  array<string> | Arrayable<array-key, string> | Closure  $types
     */
    public function acceptedFileTypes(array|Arrayable|Closure $types): static
    {
        $this->acceptedFileTypes = $types;

        return $this;
    }

    protected function setUp(): void
    {
        parent::setUp();

        $this->storeFiles(false);
        $this->maxSize(51200);
    }
}
