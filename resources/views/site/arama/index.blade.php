{{--
    Site geneli arama (Dalga C entegrasyonu, TG-APP-22, docs/kararlar.md K-CE-05). Eski sitede genel arama yoktu;
    görünüm eski sitenin parçalarıyla kurulur: başlık bandı, sözler sayfasının arama kutusu (.search-row) ve
    yazı listelerinin satırları (.list > .row). Değişkenler: $query, $searched (sorgu aranabilir mi), $groups
    (list<App\Support\Search\SearchGroup>).
--}}
@php
    use App\Domain\Site\SiteIcon;
    use App\Support\Search\SiteSearch;
    use App\Support\Site\PageMeta;
    $total = array_sum(array_map(fn($group) => count($group->hits), $groups));
@endphp
@extends('site.layouts.app', [
    'meta' => new PageMeta(title: $searched ? '“' . $query . '” araması' : 'Sitede Ara', description: 'Makaleler, denemeler, şiirler, risaleler, sohbetler, sözler ve sayfalarda arayın.', canonicalPath: '/arama', noindex: true),
])

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Sitede Ara',
        'subtitle' => 'Makaleler, denemeler, şiirler, risaleler, sohbetler, sözler ve sayfalar',
        'crumbs' => [['Ana Sayfa', '/'], ['Arama', null]],
    ])
    <section class="section">
        <div class="wrap narrow">
            <form class="search-row" action="/arama" method="get" role="search" data-test="arama-formu">
                <input class="search" type="search" name="q" value="{{ $query }}"
                    maxlength="{{ SiteSearch::MAX_QUERY_LENGTH }}" placeholder="Ara… (ör. irfan, tevekkül, Mesnevî)"
                    aria-label="Sitede ara" autocomplete="off" data-test="arama-kutusu">
                <button type="submit" class="btn btn-gold" data-test="arama-gonder">Ara</button>
            </form>

            @if ($searched)
                <p class="muted arama-ozet" data-test="arama-ozeti">
                    @if ($total === 0)
                        “{{ $query }}” için sonuç bulunamadı.
                    @else
                        “{{ $query }}” için {{ $total }} sonuç.
                    @endif
                </p>
            @endif

            @foreach ($groups as $group)
                <section class="arama-grubu" data-test="arama-grubu" data-tur="{{ $group->type->value }}">
                    <h2 class="arama-grup-baslik">{{ $group->type->pluralLabel() }}</h2>
                    <div class="list">
                        @foreach ($group->hits as $hit)
                            @if ($hit->url !== null)
                                <a class="row" href="{{ $hit->url }}" data-test="arama-sonucu">
                                    <span class="num">{{ $loop->iteration }}</span>
                                    <span class="t"><b>{{ $hit->title }}</b><span>{{ $hit->excerpt }}</span></span>
                                    @include('site.partials.icon', ['icon' => SiteIcon::Chevron])
                                </a>
                            @else
                                <div class="row arama-alinti" data-test="arama-sonucu">
                                    <span class="num">{{ $loop->iteration }}</span>
                                    <span class="t"><b>{{ $hit->title }}</b><span>{{ $hit->excerpt }}</span></span>
                                </div>
                            @endif
                        @endforeach
                    </div>
                    @if ($group->more)
                        <p class="muted arama-daha">İlk {{ count($group->hits) }} sonuç gösteriliyor; aramayı
                            daraltabilirsiniz.</p>
                    @endif
                </section>
            @endforeach
        </div>
    </section>
@endsection
