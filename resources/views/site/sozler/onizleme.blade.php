{{--
    Söz önizlemesi (TG-APP-03): sözler sayfasındaki kart ve ana sayfanın "Günün Sözü" kartı bu kayıtla.
    $saying: App\Models\Saying (taslak/zamanlanmış da olabilir).
--}}
@php use App\Support\Site\PageMeta; @endphp
@extends('site.layouts.app', ['meta' => new PageMeta(title: 'Söz önizlemesi', noindex: true)])

@section('main')
    <section class="section">
        <div class="wrap">
            @include('site.gunluk-hikmet.partials.gunun-sozu', ['saying' => $saying])
        </div>
    </section>
    <section class="section alt">
        <div class="wrap">
            <div class="soz-grid">
                @include('site.sozler.partials.soz-karti', ['saying' => $saying])
            </div>
        </div>
    </section>
@endsection
