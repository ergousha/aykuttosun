{{--
    /basinda, /basinda/dergiler, /basinda/gazeteler (#127): dergi ve gazetelerde yayımlanan çalışmalar.
    Değişkenler: $meta, $medium (PressMedium|null), $publications (Collection<PressPublication>), $manualOrder (bool).
--}}
@php
    use App\Domain\Media\MediaRole;
    use App\Domain\Press\PressMedium;
    use App\Domain\Site\SiteIcon;
    use App\Domain\Text\ExcerptGenerator;

    $pageTitle = $medium instanceof PressMedium ? $medium->pluralLabel() : PressMedium::ALL_TITLE;
    $subtitle = $medium instanceof PressMedium ? PressMedium::ALL_TITLE . ' · Aykut Tosun' : PressMedium::ALL_SUBTITLE;
    $crumbs =
        $medium instanceof PressMedium
            ? [
                ['Ana Sayfa', '/'],
                ['Yazılar', '/yazilar'],
                [PressMedium::ALL_TITLE, PressMedium::ALL_PATH],
                [$medium->pluralLabel(), null],
            ]
            : [['Ana Sayfa', '/'], ['Yazılar', '/yazilar'], [PressMedium::ALL_TITLE, null]];
    $emptyText = $medium instanceof PressMedium ? $medium->emptyText() : PressMedium::ALL_EMPTY_TEXT;
    $storageSuffix = $medium instanceof PressMedium ? $medium->value : 'tumu';
@endphp
@extends('site.layouts.app')

@section('main')
    @include('site.partials.page-head', [
        'title' => $pageTitle,
        'subtitle' => $subtitle,
        'crumbs' => $crumbs,
    ])
    <section class="section" data-basinda>
        <div class="wrap narrow">
            @include('site.basinda.partials.tabs', ['medium' => $medium])
            @if ($publications->isEmpty())
                <p class="muted" data-test="basinda-listesi-bos">{{ $emptyText }}</p>
            @else
                @include('site.partials.siralama-secici', [
                    'id' => 'basindaSort',
                    'storageKey' => 'td-sira-basinda-' . $storageSuffix,
                    'manualOrder' => $manualOrder ?? false,
                    'testPrefix' => 'basinda',
                ])
                <div class="list basinda-list" data-test="basinda-listesi" data-sira-liste data-sira-numarali>
                    @foreach ($publications as $publication)
                        @php
                            $cover = $publication->firstMedia(MediaRole::Cover);
                            $hasPdf = $publication->hasMediaFor(MediaRole::Pdf);
                            $hasExternal = $publication->safeExternalUrl() !== null;
                            $excerpt = trim((string) $publication->excerpt);
                            $summary = $excerpt !== '' ? $excerpt : trim((string) $publication->auto_excerpt);
                        @endphp
                        <a class="row basinda-row" href="{{ $publication->path() }}" data-test="basinda-satiri" data-sira-oge
                            data-sira-varsayilan="{{ $loop->index }}" data-sira-gun="{{ $publication->sortDateKey() }}"
                            data-sira-tarih="{{ $publication->sortTimestamp() }}"
                            data-sira-sira="{{ $publication->sort_order }}" data-sira-id="{{ $publication->id }}">
                            <span class="num">{{ $loop->iteration }}</span>
                            @if ($cover)
                                <span class="basinda-thumb">
                                    <x-media.picture :media="$cover" :alt="$publication->title" sizes="64px" />
                                </span>
                            @endif
                            <span class="t">
                                <span class="basinda-badges">
                                    <span class="basinda-badge">{{ $publication->medium->label() }}</span>
                                    <span
                                        class="basinda-badge basinda-badge-tur">{{ $publication->work_type->label() }}</span>
                                    @if ($hasPdf)
                                        <span class="basinda-badge basinda-badge-ek">PDF</span>
                                    @endif
                                    @if ($hasExternal)
                                        <span class="basinda-badge basinda-badge-ek">Bağlantı</span>
                                    @endif
                                </span>
                                <b data-test="basinda-satiri-baslik">{{ $publication->title }}</b>
                                <span class="basinda-kunye">
                                    {{ $publication->publication_name }}@if ($publication->issue_info)
                                        · {{ $publication->issue_info }}
                                    @endif
                                    @if ($publication->published_on)
                                        · <time
                                            datetime="{{ $publication->published_on->format('Y-m-d') }}">{{ $publication->publishedOnLabel() }}</time>
                                    @endif
                                </span>
                                @if ($summary !== '')
                                    <span class="basinda-ozet">{{ ExcerptGenerator::generate($summary, 110) }}</span>
                                @endif
                            </span>
                            @include('site.partials.icon', ['icon' => SiteIcon::Chevron])
                        </a>
                    @endforeach
                </div>
            @endif
        </div>
    </section>
@endsection
