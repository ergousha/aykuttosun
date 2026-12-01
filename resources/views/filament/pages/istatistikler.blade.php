<x-filament-panels::page data-test="istatistikler">
    <p class="fi-section-header-description">
        Sayılar ziyaretçinin kimliğini tutmadan, gün gün toplanır: çerez, IP adresi ve tarayıcı bilgisi saklanmaz;
        arama motoru ve bot ziyaretleri sayılmaz. Okunma, bir içerik sayfasının açılmasıdır; sesli dinleme,
        "Sesli Dinle" oynatıcısının o sayfada ilk kez başlatılmasıdır; söz beğenisi, söz kartındaki kalp düğmesinin
        cihaz başına ilk tıklanmasıdır.
    </p>

    {{ $this->content }}
</x-filament-panels::page>
