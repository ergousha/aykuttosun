@php
    use App\Domain\Site\MenuLocation;
    use App\Domain\Site\SiteIcon;
@endphp
{{-- Mobil alt sekme çubuğu --}}
<nav class="tabbar" aria-label="Hızlı erişim" data-test="tabbar">
    @foreach ($shell->menu(MenuLocation::Tabbar) as $item)
        @continue($item->isGroup())
        <a href="{{ $item->href }}" @class(['on' => $item->active])
            @if ($item->current) aria-current="page" @endif
            @if ($item->newTab) target="_blank" rel="noopener" @endif data-test="tabbar-link">
            @include('site.partials.icon', ['icon' => $item->icon ?? SiteIcon::Document])<span>{{ $item->label }}</span>
        </a>
    @endforeach
    <button id="tabMenu" type="button" aria-expanded="false" aria-controls="drawer" data-menu-open
        data-test="tabbar-menu">
        @include('site.partials.icon', ['icon' => SiteIcon::Menu])<span>Menü</span>
    </button>
</nav>
