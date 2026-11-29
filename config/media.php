<?php

declare(strict_types=1);

/*
| Medya kütüphanesi (TG-APP-19, TG-SEC-11, TG-SEC-12). Ayrıntılar: docs/kararlar.md K-B2-…
*/

return [

    // Yayımlanan dosyaların diski (public/media, adres /media; Apache statik sunar, Range yerleşik).
    'disk' => 'media',

    // İşlenmeyi bekleyen yüklemeler herkese açık dizine konmaz; özel diskte bekler (EXIF'li özgün dosya
    // yayımlanmadan önce temizlenir).
    'incoming_disk' => 'local',
    'incoming_directory' => 'media-incoming',

    /*
    | Tür başına en büyük dosya (bayt). TG §11: en büyük dosya 50 MB (upload_max_filesize 64M).
    | Görseller daha küçük tutulur: işleme belleği (memory_limit 256M) ve süresi (60 sn) sınırlıdır.
    */
    'max_bytes' => [
        'image' => 20 * 1024 * 1024,
        'pdf' => 50 * 1024 * 1024,
        'audio' => 50 * 1024 * 1024,
    ],

    'image' => [
        // Kod çözmeden önce başlıktan okunan boyutla denetlenir (bellek koruması).
        'max_pixels' => 50_000_000,
        'max_side' => 12_000,

        // Yayımlanan ana görselin en büyük genişliği; daha büyük görseller küçültülür (İG 5 "web'e uygun boyut").
        'max_width' => 2560,

        // WebP varyant genişlikleri (srcset). Ana görselden büyük olanlar üretilmez; ana genişlikte de bir
        // WebP varyantı her zaman üretilir.
        'widths' => [320, 640, 960, 1280, 1920],

        'quality' => [
            'jpeg' => 85,
            'webp' => 80,
        ],
    ],

    // Bu boyuta kadar olan dosyalar yükleme isteğinde hemen işlenir; daha büyükleri kuyruğa alınır
    // (database kuyruğu, zamanlayıcı her dakika boşaltır). Ses dosyaları her zaman hemen işlenir
    // (yalnızca başlık okunur, kopyalanır).
    'sync_max_bytes' => 4 * 1024 * 1024,

    // smalot/pdfparser bütün dosyayı belleğe alır; bu boyuttan büyük PDF'lerde sayfa sayısı hafif bir
    // tarama ile bulunmaya çalışılır (bulunamazsa boş kalır).
    'pdf_parse_max_bytes' => 20 * 1024 * 1024,

    // ImageMagick kaynak sınırları (bayt). PHP memory_limit'e sayılmaz; sunucuyu korumak için sınırlanır.
    'imagick_limits' => [
        'memory' => 192 * 1024 * 1024,
        'map' => 384 * 1024 * 1024,
    ],

];
