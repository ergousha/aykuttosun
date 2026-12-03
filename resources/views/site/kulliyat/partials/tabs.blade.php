{{--
    Kitaplar dinamik sekme çubuğu: /kitaplar ve /kitaplar/{slug} sayfalarında ortak.
    Yalnızca 1 görünür seri varsa gizlenir; zamanla çoğalan seriler çok satıra temiz kırılır (flex-wrap).
    Değişkenler: $tabs (Collection<int, BookSeries>), $active (?BookSeries), $defaultSeries (?BookSeries).
--}}
@if ($tabs->count() > 1)
    <nav class="kulliyat-tabs" aria-label="Kitap serileri" data-test="kulliyat-sekmeler">
        @foreach ($tabs as $tab)
            @php $isCurrent = $active !== null && $tab->is($active); @endphp
            <a href="{{ $tab->tabPath($defaultSeries) }}" @class(['on' => $isCurrent])
                @if ($isCurrent) aria-current="page" @endif
                data-test="kulliyat-sekme-{{ $tab->slug }}">{{ $tab->title }}</a>
        @endforeach
    </nav>
@endif
