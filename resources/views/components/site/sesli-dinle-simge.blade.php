{{-- Liste kartı göstergesi: App\View\Components\Site\SesliDinleSimge (K-C0-02) --}}
<span {{ $attributes->class(['sesli-dinle-simge']) }} data-test="sesli-dinle-simge">
    {!! \App\Domain\Site\SiteIcon::Headphones->svg() !!}
    Sesli Dinle
</span>
