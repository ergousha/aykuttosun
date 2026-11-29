{{--
    Önizleme çerçevesi (App\Filament\Actions\PreviewAction). Tema ve genişlik seçimi Alpine ile; tema değişince
    çerçeve "tema" parametresiyle yeniden yüklenir. Adresteki çapa (ör. eser bölümü "#giris") sorgudan ayrılır ve
    sona eklenir: "tema" çapanın içine düşerse yalnızca çapa değişir, çerçeve yeniden yüklenmez (K-CD-06).
--}}
@if ($url === null)
    <p class="fi-section-header-description" data-test="preview-unavailable">Önizleme için önce kaydı kaydedin.</p>
@else
    @php
        [$base, $fragment] = str_contains($url, '#') ? explode('#', $url, 2) : [$url, null];
    @endphp
    <div x-data="{
        theme: 'light',
        device: 'desktop',
        base: @js($base),
        fragment: @js($fragment === null ? '' : '#' . $fragment),
        viewports: @js($viewports),
        get src() { return this.base + (this.base.includes('?') ? '&' : '?') + 'tema=' + this.theme + this.fragment },
        get frameStyle() {
            const [w, h] = this.viewports[this.device];
            return this.device === 'mobile' ? { width: w + 'px', height: h + 'px', maxWidth: '100%' } : { width: '100%', maxWidth: w + 'px', height: 'min(' + h + 'px, 70vh)' };
        },
    }" class="fi-preview-frame" data-test="preview-frame">
        <div
            style="display:flex;flex-wrap:wrap;gap:12px;align-items:center;justify-content:space-between;margin-bottom:12px">
            <div style="display:flex;flex-wrap:wrap;gap:12px">
                <x-filament::tabs label="Tema" contained>
                    <x-filament::tabs.item alpine-active="theme === 'light'" x-on:click="theme = 'light'"
                        icon="heroicon-o-sun" data-test="preview-theme-light">Açık</x-filament::tabs.item>
                    <x-filament::tabs.item alpine-active="theme === 'dark'" x-on:click="theme = 'dark'"
                        icon="heroicon-o-moon" data-test="preview-theme-dark">Koyu</x-filament::tabs.item>
                </x-filament::tabs>
                <x-filament::tabs label="Görünüm" contained>
                    <x-filament::tabs.item alpine-active="device === 'mobile'" x-on:click="device = 'mobile'"
                        icon="heroicon-o-device-phone-mobile"
                        data-test="preview-device-mobile">Mobil</x-filament::tabs.item>
                    <x-filament::tabs.item alpine-active="device === 'desktop'" x-on:click="device = 'desktop'"
                        icon="heroicon-o-computer-desktop"
                        data-test="preview-device-desktop">Masaüstü</x-filament::tabs.item>
                </x-filament::tabs>
            </div>
            <x-filament::link x-bind:href="src" target="_blank" rel="noopener"
                icon="heroicon-o-arrow-top-right-on-square" data-test="preview-open-new-tab">Yeni sekmede
                aç</x-filament::link>
        </div>
        <div
            style="display:flex;justify-content:center;background:rgba(127,127,127,.12);border-radius:12px;padding:12px;overflow:auto">
            <iframe x-bind:src="src" x-bind:style="frameStyle" title="Önizleme"
                style="border:0;border-radius:8px;background:#fff;box-shadow:0 4px 18px rgba(0,0,0,.18)"
                data-test="preview-iframe"></iframe>
        </div>
    </div>
@endif
