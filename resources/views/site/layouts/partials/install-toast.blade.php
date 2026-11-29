@php
    use App\Domain\Site\SiteIcon;
    use App\Support\Site\SiteShell;
@endphp
{{-- Ana ekrana ekle davet çubuğu (site.js: mobilde 4 sn sonra, kapatılana kadar) --}}
<div class="install-toast" id="installToast" hidden data-install-toast data-test="install-toast">
    <img src="{{ $shell->setting(SiteShell::APP_ICON) }}" alt="" width="44" height="44" loading="lazy"
        decoding="async">
    <div><b>Uygulama olarak kullanın</b><span>Ana ekranınıza tek dokunuşla ekleyin.</span></div>
    <a class="btn btn-gold sm" href="/uygulama" id="toastGo" data-install-go data-test="install-toast-go">Nasıl?</a>
    <button class="icon-btn sm" id="toastClose" type="button" aria-label="Kapat" data-install-dismiss
        data-test="install-toast-close">
        @include('site.partials.icon', ['icon' => SiteIcon::Close])
    </button>
</div>
