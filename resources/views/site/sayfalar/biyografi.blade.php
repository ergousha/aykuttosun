{{--
    Biyografi (eski aykut-tosun/index.html, assets/app.js P["aykut-tosun"]). Veri: App\Support\Pages\PageRenderer
    ($page, $meta, $crumbs, $portrait, $links). Unvan satırı sayfanın alt başlığıdır.
--}}
@php
    use App\Domain\Site\SiteIcon;
    $bio = $page->biography();
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => $page->title,
        'subtitle' => $page->subtitle,
        'crumbs' => $crumbs,
    ])
    <section class="section">
        <div class="wrap narrow">
            <div @class(['bio-top', 'bio-top-solo' => $portrait === null])>
                <x-media.picture :media="$portrait" sizes="220px" :alt="$page->title" :priority="true"
                    data-test="biyografi-portre" />
                <div>
                    @if ($bio->lead !== '')
                        <p class="prose bio-lead" data-test="biyografi-giris">{{ $bio->lead }}</p>
                    @endif
                    @if ($bio->tags !== [])
                        <div class="tags" data-test="biyografi-etiketleri">
                            @foreach ($bio->tags as $tag)
                                <span class="tag">{{ $tag }}</span>
                            @endforeach
                        </div>
                    @endif
                </div>
            </div>
            <x-site.sesli-dinle :record="$page" class="mt" />
            @if ($bio->paragraphs !== [])
                <div class="prose mt" data-test="biyografi-metni">
                    @foreach ($bio->paragraphs as $paragraph)
                        <p>{{ $paragraph }}</p>
                    @endforeach
                </div>
            @endif
            @if ($bio->hasQuote())
                <div class="verse mt" data-test="biyografi-alinti">
                    <blockquote>{{ $bio->quoteText }}</blockquote>
                    @if ($bio->quoteSource !== '')
                        <span class="src">{{ $bio->quoteSource }}</span>
                    @endif
                </div>
            @endif
            @if ($bio->quoteClosing !== '')
                <p class="mt prose">{{ $bio->quoteClosing }}</p>
            @endif
            <div class="listen">
                <a class="btn btn-gold" href="/sohbetler">@include('site.partials.icon', ['icon' => SiteIcon::PlayTriangle])Sohbetler</a>
                @foreach ($links as $channel)
                    <a class="btn" href="{{ $channel->href() }}" target="_blank"
                        rel="noopener">@include('site.partials.icon', ['icon' => $channel->type->icon()]){{ $channel->type->getLabel() }}</a>
                @endforeach
            </div>
        </div>
    </section>
@endsection
