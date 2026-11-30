{{--
    Şiirler bölümü sekme navigasyonu:
      1. Ana sekmeler: Şiirler (/siirler) | Nutuklar ve Hikmetler Divânı (/siirler/divan)
      2. Divân alt başlıkları (yalnızca $activeMain === 'divan' iken): Tümü | Nutuklar | Hikmetler
    Değişkenler: $activeMain ('siirler'|'divan'), $activeSub ('tumu'|'nutuklar'|'hikmetler'|null).
--}}
@php
    use App\Domain\Poetry\PoemCategory;

    $activeSub ??= null;
@endphp
<nav class="tabs siir-tabs" aria-label="Şiirler bölümleri" data-test="siir-ana-sekmeler">
    <a href="{{ PoemCategory::Siir->listPath() }}" @class(['on' => $activeMain === 'siirler'])
        @if ($activeMain === 'siirler') aria-current="page" @endif data-test="siir-sekme-siirler">Şiirler</a>
    <a href="{{ PoemCategory::DIVAN_PATH }}" @class(['on' => $activeMain === 'divan'])
        @if ($activeMain === 'divan') aria-current="page" @endif
        data-test="siir-sekme-divan">{{ PoemCategory::DIVAN_TITLE }}</a>
</nav>

@if ($activeMain === 'divan')
    <nav class="siir-subtabs" aria-label="{{ PoemCategory::DIVAN_TITLE }} alt başlıkları" data-test="siir-divan-sekmeler">
        <a href="{{ PoemCategory::DIVAN_PATH }}" @class(['on' => $activeSub === 'tumu'])
            @if ($activeSub === 'tumu') aria-current="page" @endif data-test="siir-alt-sekme-tumu">Tümü</a>
        <a href="{{ PoemCategory::Nutuk->listPath() }}" @class(['on' => $activeSub === 'nutuklar'])
            @if ($activeSub === 'nutuklar') aria-current="page" @endif
            data-test="siir-alt-sekme-nutuklar">Nutuklar</a>
        <a href="{{ PoemCategory::Hikmet->listPath() }}" @class(['on' => $activeSub === 'hikmetler'])
            @if ($activeSub === 'hikmetler') aria-current="page" @endif
            data-test="siir-alt-sekme-hikmetler">Hikmetler</a>
    </nav>
@endif
