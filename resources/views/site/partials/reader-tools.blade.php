{{--
    Okuma araçları (eski .reader-tools): yazı boyutu küçült/büyüt ve paylaş. Sayfa .reader içindeyse üstte okuma
    ilerleme çubuğu görünür (site.js). $shareTitle / $shareText isteğe bağlıdır (varsayılan: belge başlığı).
--}}
@php
    use App\Domain\Site\SiteIcon;
@endphp
<div class="reader-tools" data-test="reader-tools">
    <button class="icon-btn sm" type="button" data-fs="-1" aria-label="Küçült" data-test="font-smaller">
        @include('site.partials.icon', ['icon' => SiteIcon::Minus])
    </button>
    <button class="icon-btn sm" type="button" data-fs="1" aria-label="Büyüt" data-test="font-larger">
        @include('site.partials.icon', ['icon' => SiteIcon::Plus])
    </button>
    <button class="icon-btn sm" type="button" data-share
        @isset($shareTitle) data-share-title="{{ $shareTitle }}" @endisset
        @isset($shareText) data-share-text="{{ $shareText }}" @endisset aria-label="Paylaş"
        data-test="share">
        @include('site.partials.icon', ['icon' => SiteIcon::Share])
    </button>
</div>
