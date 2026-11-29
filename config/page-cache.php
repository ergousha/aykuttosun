<?php

declare(strict_types=1);

/*
| Tam sayfa önbelleği (docs/uygulama-plani.md §4.4, TG-APP-24). App\Support\PageCache\PageCache.
| Anahtar bir sürüm numarası içerir; yayın içeriği veya ayar kaydedilince sürüm artar ve tüm sayfalar
| anında geçersiz olur. Eski girdiler TTL dolunca silinir.
*/
return [
    'enabled' => (bool) env('PAGE_CACHE_ENABLED', true),

    // Paylaşımlı barındırmada dosya önbelleği; testlerde "array".
    'store' => env('PAGE_CACHE_STORE', 'file'),

    // Saniye. Sürüm artışı geçersizleştirmeyi zaten sağlar; TTL yalnızca eski girdilerin temizlenmesi içindir.
    'ttl' => (int) env('PAGE_CACHE_TTL', 7 * 24 * 60 * 60),
];
