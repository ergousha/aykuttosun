{{-- Duyarlı görsel: App\View\Components\Media\Picture (API ve örnekler sınıfın açıklamasında). --}}
<picture>
    @if ($srcset() !== '')
        <source type="image/webp" srcset="{{ $srcset() }}" sizes="{{ $sizes }}">
    @endif
    <img src="{{ $src() }}" alt="{{ $altText() }}"
        @if ($media?->width) width="{{ $media->width }}" @endif
        @if ($media?->height) height="{{ $media->height }}" @endif loading="{{ $loading() }}"
        decoding="{{ $priority ? 'sync' : 'async' }}" @if ($priority) fetchpriority="high" @endif
        {{ $attributes }}>
</picture>
