@php
    use App\Domain\Site\MenuLocation;
    use App\Domain\Site\SiteIcon;
    $logoSize = $shell->logoSize();
@endphp
<header class="topbar" id="topbar" data-test="site-baslik">
    <div class="topbar-in" data-test="site-baslik-ici">
        <a class="brand" href="/" aria-label="Ana sayfa" data-test="brand-link">
            <img class="brand-logo" src="{{ $shell->logoUrl() }}" alt="{{ $shell->siteName() }}"
                @if ($logoSize) width="{{ $logoSize[0] }}" height="{{ $logoSize[1] }}" @endif>
        </a>
        <nav class="desk-nav" aria-label="Ana menü" data-test="site-menu">
            @foreach ($shell->menu(MenuLocation::Header) as $item)
                @continue($item->isGroup())
                <a href="{{ $item->href }}" @class(['on' => $item->active])
                    @if ($item->current) aria-current="page" @endif
                    @if ($item->newTab) target="_blank" rel="noopener" @endif
                    data-test="nav-header-link">{{ $item->label }}</a>
            @endforeach
        </nav>
        <div class="top-actions" data-test="site-ust-eylemler">
            <button class="icon-btn" id="themeBtn" type="button" aria-label="Koyu / açık tema" data-theme-toggle
                data-test="tema-dugmesi">
                @include('site.partials.icon', ['icon' => SiteIcon::Moon])
            </button>
            <button class="icon-btn share-btn" id="shareBtn" type="button" aria-label="Bu sayfayı paylaş" data-share
                data-test="header-share">
                <span class="share-ic-default">@include('site.partials.icon', ['icon' => SiteIcon::Share])</span>
                <span class="share-ic-ios">@include('site.partials.icon', ['icon' => SiteIcon::IosShare])</span>
            </button>
            <a class="btn btn-gold install-top" href="/uygulama" data-test="install-top-link">
                @include('site.partials.icon', ['icon' => SiteIcon::Download])Uygulama
            </a>
            <button class="icon-btn menu-btn" id="menuBtn" type="button" aria-label="Menüyü aç" aria-expanded="false"
                aria-controls="drawer" data-menu-open data-test="menu-open">
                @include('site.partials.icon', ['icon' => SiteIcon::Menu])
            </button>
        </div>
    </div>
</header>
