{{--
    /yazilar (eski assets/app.js P.yazilar): makale ve deneme kartları, sayılarıyla. Değişkenler: $meta,
    $articleCount, $essayCount, $poemCount (şiir modülü yoksa null).
--}}
@php
    use App\Domain\Content\ContentType;
    use App\Domain\Site\SiteIcon;
    use App\Support\Writings\WritingMeta;
@endphp
@extends('site.layouts.app')

@section('main')
    @include('site.partials.page-head', [
        'title' => 'Yazılar',
        'subtitle' => 'Makaleler ve denemeler: kalbe, ahlâka ve tefekküre dair.',
        'crumbs' => [['Ana Sayfa', '/'], ['Yazılar', null]],
    ])
    <section class="section">
        <div class="wrap">
            <div class="grid g3" data-test="yazilar-kartlari">
                <a class="card" href="/makaleler" data-test="yazilar-makaleler">
                    <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Pen])</div>
                    <h3>Makaleler</h3>
                    <p>{{ $articleCount }} makale · {{ WritingMeta::topics(ContentType::Makale) }}</p>
                    <span class="more">Oku @include('site.partials.icon', ['icon' => SiteIcon::Arrow])</span>
                </a>
                <a class="card" href="/denemeler" data-test="yazilar-denemeler">
                    <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Feather])</div>
                    <h3>Denemeler</h3>
                    <p>{{ $essayCount }} deneme · {{ WritingMeta::topics(ContentType::Deneme) }}</p>
                    <span class="more">Oku @include('site.partials.icon', ['icon' => SiteIcon::Arrow])</span>
                </a>
                {{-- ENTEGRASYON: Şiir kartı C3'ün modeli (App\Models\Poem, ContentType::Siir) varsa görünür; sayı
                     WritingCatalog::poemCount() ile. C3 birleştirilince /siirler adresi ve sayının doğruluğu denetlenmeli. --}}
                @if ($poemCount !== null)
                    <a class="card" href="/siirler" data-test="yazilar-siirler">
                        <div class="card-ico">@include('site.partials.icon', ['icon' => SiteIcon::Quote])</div>
                        <h3>Şiirler</h3>
                        <p>{{ $poemCount }} şiir · {{ WritingMeta::topics(ContentType::Siir) }}</p>
                        <span class="more">Oku @include('site.partials.icon', ['icon' => SiteIcon::Arrow])</span>
                    </a>
                @endif
            </div>
        </div>
    </section>
@endsection
