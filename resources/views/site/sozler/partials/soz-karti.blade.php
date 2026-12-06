{{--
    Söz kartı (eski .soz figure). Kopyala: imzalı ("“…” — Aykut Tosun", data-copy-signed); Paylaş: data-share-quote.
    Ses dosyası varsa kartta "Sesli Dinle" oynatıcısı (K-C0-02). $saying: App\Models\Saying
--}}
@php use App\Domain\Site\SiteIcon; @endphp
<figure class="soz" data-soz data-test="soz-karti" data-sira-oge data-sira-varsayilan="{{ $sortIndex ?? 0 }}"
    data-sira-tarih="{{ $saying->sortTimestamp() }}" data-sira-sira="{{ $saying->sort_order }}"
    data-sira-id="{{ $saying->id }}">
    <button type="button" class="icon-btn soz-begen" data-soz-begen="{{ $saying->id }}"
        data-begen-url="{{ route('site.begen', ['id' => $saying->id], false) }}" aria-pressed="false"
        aria-label="Sözü beğen" data-test="soz-begen">@include('site.partials.icon', ['icon' => SiteIcon::Heart])</button>
    <blockquote data-test="soz-metni">{{ $saying->text }}</blockquote>
    <x-site.sesli-dinle :record="$saying" baslik="Söz" class="soz-dinle" />
    <div class="act">
        <button type="button" class="icon-btn sm" data-copy-text="{{ $saying->text }}" data-copy-signed
            aria-label="Kopyala" data-test="soz-kopyala">@include('site.partials.icon', ['icon' => SiteIcon::Copy])</button>
        <button type="button" class="icon-btn sm" data-share-quote="{{ $saying->text }}" aria-label="Paylaş"
            data-test="soz-paylas">@include('site.partials.icon', ['icon' => SiteIcon::Share])</button>
    </div>
</figure>
