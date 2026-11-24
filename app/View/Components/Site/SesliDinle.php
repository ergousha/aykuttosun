<?php

declare(strict_types=1);

namespace App\View\Components\Site;

use App\Domain\Content\ContentType;
use App\Domain\Media\FileSize;
use App\Domain\Media\MediaRole;
use App\Models\Media;
use App\Support\Content\ContentModels;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\View\Component;

/**
 * "Sesli Dinle" oynatıcısı (TG-APP-21, İG §4.2/§7, K-C0-02):
 *
 *     <x-site.sesli-dinle :record="$article" />
 *     <x-site.sesli-dinle :record="$poem" baslik="Şiiri dinleyin" class="mt" />
 *
 * Kaydın yayımlanmış ses dosyası (HasMedia, MediaRole::Audio) yoksa HİÇBİR işaretleme üretmez. Varsa yerel
 * <audio preload="none"> (dosya Apache'den /media altından, Range ile) ve özel denetimler: oynat/duraklat,
 * 15 sn geri/ileri, konum çubuğu, geçen/toplam süre. Davranış resources/js/moduller/sesli-dinle.js'tedir
 * (olay delegasyonu); ilk oynatmada bir kez GET /i/dinle/{tür}/{id} gönderilir (tür dinlenebilirse).
 */
final class SesliDinle extends Component
{
    public readonly ?Media $audio;

    public readonly ?string $listenUrl;

    public function __construct(
        public ?Model $record = null,
        public ?string $baslik = null,
    ) {
        $this->audio = RecordMedia::first($record, MediaRole::Audio);
        $this->listenUrl = $this->resolveListenUrl();
    }

    public function shouldRender(): bool
    {
        return $this->audio instanceof Media;
    }

    public function src(): string
    {
        return (string) $this->audio?->url();
    }

    public function duration(): int
    {
        return max(0, (int) $this->audio?->duration);
    }

    public function totalTime(): string
    {
        return $this->duration() > 0 ? FileSize::duration($this->duration()) : '--:--';
    }

    public function title(): string
    {
        $title = $this->baslik ?? ($this->record instanceof Model ? $this->record->getAttribute('title') : null);

        return is_string($title) && $title !== '' ? $title : 'Sesli Dinle';
    }

    public function render(): View
    {
        return view('components.site.sesli-dinle');
    }

    private function resolveListenUrl(): ?string
    {
        if (! $this->audio instanceof Media || ! $this->record instanceof Model) {
            return null;
        }

        $type = app(ContentModels::class)->typeFor($this->record);
        $key = $this->record->getKey();

        if (! $type instanceof ContentType || ! $type->listenable() || ! is_numeric($key)) {
            return null;
        }

        return route('site.dinle', ['tur' => $type->value, 'id' => (int) $key], absolute: false);
    }
}
