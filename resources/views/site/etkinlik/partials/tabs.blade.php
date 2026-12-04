{{--
    İki sekmeli etkinlik çubuğu (#65): /kitaplar ile aynı .kulliyat-tabs bileşeni.
    Değişken: $active ('acik' | 'tevhidhane').
--}}
<nav class="kulliyat-tabs" aria-label="Etkinlik kategorileri" data-test="etkinlik-sekmeler">
    <a href="{{ route('site.etkinlikler') }}" @class(['on' => $active === 'acik'])
        @if ($active === 'acik') aria-current="page" @endif data-test="etkinlik-sekme-acik">Açık
        Etkinlikler</a>
    <a href="{{ route('site.etkinlikler.tevhidhane') }}" @class(['on' => $active === 'tevhidhane'])
        @if ($active === 'tevhidhane') aria-current="page" @endif data-test="etkinlik-sekme-tevhidhane">Tevhidhâne</a>
</nav>
