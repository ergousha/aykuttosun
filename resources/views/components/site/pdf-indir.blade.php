{{-- "PDF olarak indir": App\View\Components\Site\PdfIndir (K-C0-02) --}}
@if ($bare)
    <a {{ $attributes->class(['btn', 'sm']) }} href="{{ $pdf?->url() }}" target="_blank" rel="noopener" download
        data-test="pdf-indir">{!! \App\Domain\Site\SiteIcon::Download->svg() !!}{{ $label }}</a>
@else
    <p class="download-row">
        <a {{ $attributes->class(['btn', 'sm']) }} href="{{ $pdf?->url() }}" target="_blank" rel="noopener" download
            data-test="pdf-indir">{!! \App\Domain\Site\SiteIcon::Download->svg() !!}{{ $label }}</a>
    </p>
@endif
