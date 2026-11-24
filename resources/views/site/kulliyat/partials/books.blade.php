{{--
    Eser kartları ızgarası (eski app.js books()): kapak, ad, alt başlık (yoksa "İrfan Risaleleri – 1"), "Oku" ve
    (yalnızca yayımlanmış PDF varsa) "PDF". Ana sayfa vitrini de kullanabilir:

        @include('site.kulliyat.partials.books', ['books' => $series->visibleBooks])

    $books: iterable<App\Models\Book> — series ve media.variants önceden yüklü olmalı (KulliyatCatalog::shelves()).
--}}
@php
    use App\Domain\Media\MediaRole;
    use App\Domain\Site\SiteIcon;
@endphp
<div class="grid books">
    @foreach ($books as $book)
        @php($readUrl = route('site.risale', ['slug' => $book->slug], absolute: false))
        <div class="book" data-test="eser-karti">
            <a class="cover" href="{{ $readUrl }}" aria-label="{{ $book->seriesShortLabel() }}: {{ $book->title }}"
                data-test="eser-kapak">
                <x-media.picture :media="$book->firstMedia(MediaRole::Cover)" sizes="(min-width: 860px) 240px, 45vw" :alt="$book->seriesShortLabel() . ': ' . $book->title" />
            </a>
            <a class="book-t" href="{{ $readUrl }}" data-test="eser-basligi"><b>{{ $book->title }}</b></a>
            <small>{{ $book->subtitle !== null && $book->subtitle !== '' ? $book->subtitle : $book->seriesLabel() }}</small>
            <div class="book-btns">
                <a class="btn btn-gold sm" href="{{ $readUrl }}"
                    data-test="eser-oku">@include('site.partials.icon', ['icon' => SiteIcon::Book])Oku</a>
                <x-site.pdf-indir :record="$book" :bare="true" label="PDF" />
            </div>
        </div>
    @endforeach
</div>
