{{--
    Günün Sözü kartı (eski index.html .quote-big). Paylaş düğmesi sözü "“…” — Aykut Tosun" imzasıyla paylaşır
    (data-share-quote, K-B3-01). Ses dosyası varsa "Sesli Dinle" oynatıcısı (K-C0-02). $saying: App\Models\Saying
--}}
@php use App\Domain\Site\SiteIcon; @endphp
<div class="quote-big" data-test="gunun-sozu">
    <span class="eyebrow">Günün Sözü</span>
    <blockquote data-test="gunun-sozu-metin">{{ $saying->text }}</blockquote>
    <cite>Aykut Tosun</cite>
    <div class="q-actions">
        <button type="button" class="btn sm" data-share-quote="{{ $saying->text }}" data-test="gunun-sozu-paylas">
            @include('site.partials.icon', ['icon' => SiteIcon::Share])Paylaş
        </button>
        <a class="btn sm" href="/sozler">Tüm Sözler</a>
    </div>
    <x-site.sesli-dinle :record="$saying" baslik="Günün Sözü" class="gunun-sozu-dinle" />
</div>
