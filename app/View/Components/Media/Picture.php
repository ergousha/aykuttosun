<?php

declare(strict_types=1);

namespace App\View\Components\Media;

use App\Models\Media;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * Duyarlı görsel (TG-APP-19): WebP srcset'li <picture>, genişlik/yükseklik (CLS yok), tembel yükleme.
 *
 *   <x-media.picture :media="$article->firstMedia(MediaRole::Cover)" sizes="(min-width: 768px) 720px, 100vw" class="cover" />
 *   <x-media.picture :media="$portrait" :priority="true" alt="Aykut Tosun" />   // LCP görseli: eager + fetchpriority=high
 *
 * Medya yoksa, görsel değilse veya henüz yayımlanmadıysa (işleniyor) hiçbir şey üretmez.
 * Ek öznitelikler (class, data-test …) <img> öğesine yazılır. alt verilmezse medyanın alternatif metni.
 */
final class Picture extends Component
{
    public function __construct(
        public ?Media $media = null,
        public string $sizes = '100vw',
        public ?string $alt = null,
        public bool $lazy = true,
        public bool $priority = false,
    ) {}

    public function shouldRender(): bool
    {
        return $this->media instanceof Media && $this->media->isImage() && $this->media->isReady();
    }

    public function src(): string
    {
        return (string) $this->media?->url();
    }

    public function srcset(): string
    {
        return (string) $this->media?->webpSrcset();
    }

    public function altText(): string
    {
        return $this->alt ?? (string) $this->media?->alt;
    }

    public function loading(): string
    {
        return $this->lazy && ! $this->priority ? 'lazy' : 'eager';
    }

    public function render(): View
    {
        return view('components.media.picture');
    }
}
