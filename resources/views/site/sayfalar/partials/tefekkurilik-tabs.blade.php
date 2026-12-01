{{--
    Tefekkürîlik dinamik sekme çubuğu (K-ED-12): /tefekkurilik ve /tefekkurilik/{slug} sayfalarında ortak.
    Yalnızca 1 görünür sekme varsa gizlenir; zamanla çoğalan başlıklar çok satıra temiz kırılır (flex-wrap).
    Değişkenler: $tabs (Collection<int, Page>), $page (Page).
--}}
@if ($tabs->count() > 1)
    <nav class="tefekkurilik-tabs" aria-label="Tefekkürîlik bölümleri" data-test="tefekkurilik-sekmeler">
        @foreach ($tabs as $tab)
            @php $isCurrent = $tab->is($page); @endphp
            <a href="{{ $tab->path() }}" @class(['on' => $isCurrent])
                @if ($isCurrent) aria-current="page" @endif
                data-test="tefekkurilik-sekme-{{ $tab->slug }}">{{ $tab->navLabel() }}</a>
        @endforeach
    </nav>
@endif
