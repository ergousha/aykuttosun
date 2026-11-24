{{--
    Âyet/hadis önizlemesi (TG-APP-03): ana sayfadaki "Günün Âyeti / Günün Hadîs-i Şerîfi" kartı bu kayıtla.
    $verse (Verse|null), $hadith (Hadith|null).
--}}
@php use App\Support\Site\PageMeta; @endphp
@extends('site.layouts.app', [
    'meta' => new PageMeta(title: $verse ? 'Âyet önizlemesi' : 'Hadis önizlemesi', noindex: true),
])

@section('main')
    <section class="section">
        <div class="wrap">
            <div class="grid g2">
                @if ($verse)
                    @include('site.gunluk-hikmet.partials.ayet', ['verse' => $verse])
                @endif
                @if ($hadith)
                    @include('site.gunluk-hikmet.partials.hadis', ['hadith' => $hadith])
                @endif
            </div>
        </div>
    </section>
@endsection
