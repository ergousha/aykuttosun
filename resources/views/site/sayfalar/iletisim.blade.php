{{--
    İletişim (eski iletisim/index.html, assets/app.js P.iletisim): iki sütun, kanallar B3'ün contact_channels
    tablosundan (Site › İletişim Kanalları). Başlık, giriş metni ve sütun başlıkları sayfada düzenlenir.
    Veri: App\Support\Pages\PageRenderer ($page, $meta, $crumbs, $columns).
--}}
@php
    use App\Domain\Site\ContactGroup;
    $contact = $page->contact();
@endphp
@extends('site.layouts.app', ['meta' => $meta])

@section('main')
    @include('site.partials.page-head', [
        'title' => $page->title,
        'subtitle' => $page->subtitle,
        'crumbs' => $crumbs,
    ])
    <section class="section">
        <div class="wrap">
            <div class="grid g2">
                @foreach ([ContactGroup::School, ContactGroup::Author] as $group)
                    <div class="card" data-test="iletisim-{{ $group->value }}">
                        <h3>{{ $contact->heading($group) }}</h3>
                        <div class="contact-list">
                            @foreach ($columns[$group->value] as $channel)
                                <a href="{{ $channel->href() }}"
                                    @if ($channel->isExternal()) target="_blank" rel="noopener" @endif
                                    data-test="iletisim-kanali">
                                    <span class="ci {{ $channel->type->cssClass() }}">@include('site.partials.icon', ['icon' => $channel->type->icon()])</span>
                                    <span><b>{{ $channel->label }}</b>
                                        @if (filled($channel->handle))
                                            <small>{{ $channel->handle }}</small>
                                        @endif
                                    </span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        </div>
    </section>
@endsection
