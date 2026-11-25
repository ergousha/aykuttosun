<?php

declare(strict_types=1);

namespace App\Support\Legacy;

use App\Domain\Legacy\ContentHash;
use App\Domain\Legacy\FormatProfile;

/**
 * Eski veriden gelen bir öğenin hedef kayda yazılacak hâli.
 *
 * - content: aktarımın yönettiği içerik alanları. Her çalıştırmada kaynakla karşılaştırılır; kayda panelden
 *   dokunulmamışsa güncellenir (K-D4-03).
 * - createOnly: yalnızca kayıt ilk kez oluşturulurken yazılır (yayın durumu, yayın tarihi, sıra …); editörün yayından
 *   kaldırması veya sıralaması sonraki aktarımda geri alınmaz ve "panelde düzenlendi" sayılmaz.
 * - media: rol → medya anahtarı (LegacyMediaCatalog).
 * - profile: eski kaynaktan çıkarılan biçim özeti; hedefin özetiyle karşılaştırılır.
 */
final readonly class ImportItem
{
    /**
     * @param  array<string, mixed>  $content
     * @param  array<string, mixed>  $createOnly
     * @param  array<string, string>  $media
     */
    public function __construct(
        public string $key,
        public string $label,
        public array $content,
        public array $createOnly = [],
        public array $media = [],
        public ?FormatProfile $profile = null,
    ) {}

    public function sourceHash(): string
    {
        return ContentHash::of(['content' => $this->content, 'media' => $this->media]);
    }

    /**
     * @return list<string>
     */
    public function fields(): array
    {
        return array_keys($this->content);
    }
}
