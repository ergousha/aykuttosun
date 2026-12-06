{{--
    Ziyaretçi listesi istemci tarafı sıralama seçici (tam sayfa önbelleği ve çevrimdışı uyumlu, katı CSP).
    Değişkenler: $id (string), $storageKey (string), $manualOrder (bool), $testPrefix (string), $inline (bool).
--}}
@php
    $testPrefix ??= 'liste';
    $inline ??= false;
@endphp
<div class="{{ $inline ? 'sira-secici sira-secici-satir' : 'sira-cubugu' }}"
    data-test="{{ $testPrefix }}-siralama-cubugu">
    <label class="sira-etiket" for="{{ $id }}">Sırala</label>
    <select class="sira-sec" id="{{ $id }}" autocomplete="off" data-liste-sira
        data-sira-anahtar="{{ $storageKey }}" data-sira-varsayilan-mod="{{ $manualOrder ? 'varsayilan' : 'yeni' }}"
        data-test="{{ $testPrefix }}-siralama">
        @if ($manualOrder)
            <option value="varsayilan" selected>Varsayılan sıra</option>
        @endif
        <option value="yeni" @selected(!$manualOrder)>Yeniden eskiye</option>
        <option value="eski">Eskiden yeniye</option>
    </select>
    <span class="sira-durum" role="status" aria-live="polite" data-sira-durum
        data-test="{{ $testPrefix }}-siralama-durum"></span>
</div>
