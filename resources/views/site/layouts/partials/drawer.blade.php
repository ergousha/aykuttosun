@php
    use App\Domain\Site\MenuLocation;
    use App\Domain\Site\SiteIcon;
@endphp
{{-- Mobil çekmece menü --}}
<div class="drawer-bg" id="drawerBg" data-menu-close data-test="menu-backdrop"></div>
<aside class="drawer" id="drawer" aria-label="Menü" data-test="drawer">
    <div class="drawer-head">
        <span>Menü</span>
        <button class="icon-btn" id="closeDrawer" type="button" aria-label="Menüyü kapat" data-menu-close
            data-test="menu-close">
            @include('site.partials.icon', ['icon' => SiteIcon::Close])
        </button>
    </div>
    <nav>
        @foreach ($shell->menu(MenuLocation::Drawer) as $item)
            @if ($item->isGroup())
                <p class="drawer-group">{{ $item->label }}</p>
            @else
                <a href="{{ $item->href }}" @class(['on' => $item->current])
                    @if ($item->current) aria-current="page" @endif
                    @if ($item->newTab) target="_blank" rel="noopener" @endif
                    data-test="drawer-link">{{ $item->label }}</a>
            @endif
            @foreach ($item->children as $child)
                <a href="{{ $child->href }}" @class(['sub', 'on' => $child->current])
                    @if ($child->current) aria-current="page" @endif
                    @if ($child->newTab) target="_blank" rel="noopener" @endif
                    data-test="drawer-link">{{ $child->label }}</a>
            @endforeach
        @endforeach
        <a class="drawer-app hide-standalone" href="/uygulama" data-test="drawer-app-link">📱 Telefona uygulama olarak
            ekle</a>
        <button class="drawer-app drawer-app-share show-standalone" type="button" data-share-site
            data-test="drawer-share-site">@include('site.partials.icon', ['icon' => SiteIcon::Share])Uygulamayı Paylaş</button>
    </nav>
</aside>
