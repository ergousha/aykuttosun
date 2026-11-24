{{--
    Söz kartı (eski .soz figure). Kopyala: imzalı ("“…” — Aykut Tosun", data-copy-signed); Paylaş: data-share-quote.
    Ses dosyası varsa kartta "Sesli Dinle" oynatıcısı (K-C0-02). $saying: App\Models\Saying
--}}
@php use App\Domain\Site\SiteIcon; @endphp
<figure class="soz" data-soz data-test="soz-karti">
    <blockquote data-test="soz-metni">{{ $saying->text }}</blockquote>
    <x-site.sesli-dinle :record="$saying" baslik="Söz" class="soz-dinle" />
    <div class="act">
        <button type="button" class="icon-btn sm" data-copy-text="{{ $saying->text }}" data-copy-signed
            aria-label="Kopyala" data-test="soz-kopyala">@include('site.partials.icon', ['icon' => SiteIcon::Copy])</button>
        <button type="button" class="icon-btn sm" data-share-quote="{{ $saying->text }}" aria-label="Paylaş"
            data-test="soz-paylas">@include('site.partials.icon', ['icon' => SiteIcon::Share])</button>
    </div>
</figure>
