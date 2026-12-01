@php
    use App\Domain\Site\MenuLocation;
    use App\Domain\Site\SiteIcon;
    use App\Support\Search\SiteSearch;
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
            <button class="icon-btn search-toggle" id="searchBtn" type="button" aria-label="Sitede ara"
                aria-expanded="false" aria-controls="siteSearch" data-search-open data-test="header-search-open">
                @include('site.partials.icon', ['icon' => SiteIcon::Search])
            </button>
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
        <form class="header-search" id="siteSearch" action="/arama" method="get" role="search"
            aria-label="Site içi arama" inert data-header-search data-test="header-search-form">
            <input class="header-search-input" type="search" name="q"
                maxlength="{{ SiteSearch::MAX_QUERY_LENGTH }}" placeholder="Sitede ara…" aria-label="Aranacak kelime"
                autocomplete="off" data-header-search-input data-test="header-search-input">
            <button class="icon-btn header-search-submit" type="submit" aria-label="Ara"
                data-test="header-search-submit">
                @include('site.partials.icon', ['icon' => SiteIcon::Search])
            </button>
            <button class="icon-btn header-search-close" type="button" aria-label="Aramayı kapat" data-search-close
                data-test="header-search-close">
                @include('site.partials.icon', ['icon' => SiteIcon::Close])
            </button>
        </form>
    </div>
</header>
