<?php

declare(strict_types=1);

// Filament'in Türkçe dil dosyasında eksik olan anahtarlar (docs/kararlar.md K-CD-12). Laravel bu dosyayı paketin
// tr dosyasının üzerine birleştirir; burada yalnızca eksikler vardır (ekran okuyucular ham anahtar okumasın diye).
return [
    'field' => [
        'instructions' => 'Sonuçlara geçmek için aşağı ok tuşuna basın. Sonuçlar arasında yukarı ve aşağı oklarla dolaşın, sonuç işlemlerine Tab ile ulaşın. Sonuçları kapatmak için Escape tuşuna basın.',
    ],
    'results_label' => 'Genel arama sonuçları',
    'results_count' => ':count sonuç gösteriliyor.|:count sonuç gösteriliyor.',
    'loading_message' => 'Aranıyor...',
    'failure_message' => 'Arama tamamlanamadı. Yeniden denemek için sayfayı yenileyin.',
];
